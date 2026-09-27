<?php

namespace Tests\Feature\Infrastructure;

use App\Console\Commands\InfrastructureCheck;
use App\Support\Infrastructure\InfrastructureProbe;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InfrastructureCheckCommandTest extends TestCase
{
    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // No Redis server in the unit-test environment; the live check runs against the Docker stack.
        $this->partialMock(InfrastructureProbe::class)->shouldReceive('checkRedis')->andReturnNull();

        $this->storageRoot = sys_get_temp_dir().'/carpet-infra-check-'.uniqid();
        config(['filesystems.disks.local.root' => $this->storageRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storageRoot);

        parent::tearDown();
    }

    public function test_passes_when_every_dependency_responds(): void
    {
        Cache::put(InfrastructureCheck::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp());

        $this->artisan('infra:check', ['--queue-timeout' => 2])
            ->expectsOutputToContain('probe job processed')
            ->expectsOutputToContain('write/read/delete ok')
            ->assertSuccessful();

        $this->assertSame([], File::allFiles($this->storageRoot), 'probe object must be cleaned up');
    }

    public function test_fails_when_the_scheduler_has_never_run(): void
    {
        $this->artisan('infra:check', ['--queue-timeout' => 2])
            ->expectsOutputToContain('is the scheduler running?')
            ->assertFailed();
    }

    public function test_fails_when_the_scheduler_heartbeat_is_stale(): void
    {
        Cache::put(InfrastructureCheck::SCHEDULER_HEARTBEAT_KEY, now()->subMinutes(5)->getTimestamp());

        $this->artisan('infra:check', ['--queue-timeout' => 2])
            ->expectsOutputToContain('appears stalled')
            ->assertFailed();
    }

    public function test_scheduler_heartbeat_is_registered_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->firstWhere('description', 'infrastructure-heartbeat');

        $this->assertNotNull($event, 'infra:check relies on the infrastructure-heartbeat scheduled task');
        $this->assertSame('* * * * *', $event->expression);
    }
}
