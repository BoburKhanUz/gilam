<?php

namespace Tests\Feature\Infrastructure;

use App\Console\Commands\OperationsHeartbeat;
use App\Support\Infrastructure\InfrastructureProbe;
use App\Support\Operations\OperationsAlerts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/** Phase 16: the production heartbeat pings only when healthy and alerts (once) when not. */
class OperationsHeartbeatCommandTest extends TestCase
{
    use RefreshDatabase;

    private const HEARTBEAT = 'https://heartbeat.example.test/ping/3f0c';

    private const TELEGRAM = 'https://api.telegram.org/bot*';

    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // No Redis server in the unit-test environment.
        $this->partialMock(InfrastructureProbe::class)->shouldReceive('checkRedis')->andReturnNull();

        $this->storageRoot = sys_get_temp_dir().'/carpet-heartbeat-'.uniqid();
        config([
            'filesystems.disks.local.root' => $this->storageRoot,
            'ops.heartbeat.url' => self::HEARTBEAT,
            'ops.heartbeat.queue_timeout_seconds' => 2,
            'ops.alerts.telegram_bot_token' => '123456:test-token',
            'ops.alerts.telegram_chat_id' => '-1001',
            'ops.alerts.store' => 'array',
        ]);

        Http::fake([
            'heartbeat.example.test/*' => Http::response('OK'),
            'api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storageRoot);

        parent::tearDown();
    }

    public function test_healthy_run_pings_the_heartbeat_and_sends_no_alert(): void
    {
        $this->artisan(OperationsHeartbeat::class)
            ->expectsOutputToContain('database, redis, queue, storage ok; heartbeat sent')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->url() === self::HEARTBEAT && $r->method() === 'GET');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'api.telegram.org'));
        $this->assertSame([], File::allFiles($this->storageRoot), 'the storage probe object is cleaned up');
    }

    public function test_failing_check_alerts_and_withholds_the_ping(): void
    {
        $this->failStorage('object store unreachable');

        $this->artisan(OperationsHeartbeat::class)
            ->expectsOutputToContain('storage: RuntimeException: object store unreachable')
            ->assertFailed();

        Http::assertNotSent(fn (Request $r) => $r->url() === self::HEARTBEAT);
        Http::assertSent(function (Request $r) {
            return str_starts_with($r->url(), 'https://api.telegram.org/bot123456:test-token/sendMessage')
                && $r['chat_id'] === '-1001'
                && str_contains($r['text'], '[testing]')
                && str_contains($r['text'], 'health checks failing')
                && str_contains($r['text'], '- storage: RuntimeException: object store unreachable');
        });
    }

    public function test_the_same_alert_is_sent_once_per_cooldown(): void
    {
        $this->failStorage('object store unreachable');

        $this->artisan(OperationsHeartbeat::class)->assertFailed();
        $this->artisan(OperationsHeartbeat::class)->assertFailed();

        Http::assertSentCount(1);
    }

    public function test_recovery_is_announced_once(): void
    {
        $probe = $this->partialMock(InfrastructureProbe::class);
        $probe->shouldReceive('checkRedis')->andReturnNull();
        $probe->shouldReceive('checkStorage')->once()->andThrow(new RuntimeException('object store unreachable'));
        $probe->shouldReceive('checkStorage')->andReturnNull();

        $this->artisan(OperationsHeartbeat::class)->assertFailed();
        $this->artisan(OperationsHeartbeat::class)->assertSuccessful();
        $this->artisan(OperationsHeartbeat::class)->assertSuccessful();

        $telegram = Http::recorded(fn (Request $r) => str_contains($r->url(), 'api.telegram.org'))->map(fn ($pair) => $pair[0]['text'])->values();
        $this->assertCount(2, $telegram);
        $this->assertStringContainsString('health checks failing', $telegram[0]);
        $this->assertStringContainsString('health checks passing again', $telegram[1]);
        $this->assertCount(2, Http::recorded(fn (Request $r) => $r->url() === self::HEARTBEAT), 'both healthy runs ping');
    }

    public function test_failed_jobs_are_a_warning_and_the_ping_still_goes_out(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'RuntimeException: push provider unavailable',
            'failed_at' => now()->subMinute(),
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'RuntimeException: older failure',
            'failed_at' => now()->subHour(),
        ]);

        $this->artisan(OperationsHeartbeat::class)
            ->expectsOutputToContain('1 queued job(s) failed in the last 5 minutes')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->url() === self::HEARTBEAT);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.telegram.org')
            && str_contains($r['text'], '1 queued job(s) failed in the last 5 minutes'));
    }

    public function test_nothing_is_sent_when_not_configured(): void
    {
        config(['ops.heartbeat.url' => null, 'ops.alerts.telegram_bot_token' => null]);
        $this->failStorage('object store unreachable');

        $this->artisan(OperationsHeartbeat::class)->assertFailed();

        Http::assertNothingSent();
    }

    public function test_an_unreachable_telegram_never_breaks_the_command(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));
        $this->failStorage('object store unreachable');

        $this->artisan(OperationsHeartbeat::class)->assertFailed();
    }

    public function test_reason_never_carries_sql_bindings_or_connection_details(): void
    {
        $e = new QueryException('pgsql', 'select * from users where phone = ?', ['+998901234567'], new PDOException('SQLSTATE[08006] could not connect to server'));

        $reason = OperationsAlerts::reason($e);

        $this->assertSame('QueryException: SQLSTATE[08006] could not connect to server', $reason);
        $this->assertStringNotContainsString('+998', $reason);
    }

    public function test_scheduled_every_five_minutes_in_the_background_only_when_enabled(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'ops:heartbeat'));

        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->runInBackground);
        $this->assertFalse($event->withoutOverlapping, 'an overlap lock would need Redis, the thing being checked');

        config(['ops.heartbeat.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));

        config(['ops.heartbeat.enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }

    private function failStorage(string $message): void
    {
        $probe = $this->partialMock(InfrastructureProbe::class);
        $probe->shouldReceive('checkRedis')->andReturnNull();
        $probe->shouldReceive('checkStorage')->andThrow(new RuntimeException($message));
    }
}
