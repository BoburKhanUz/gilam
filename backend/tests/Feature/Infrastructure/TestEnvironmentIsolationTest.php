<?php

namespace Tests\Feature\Infrastructure;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\RecordingSentryHttpClient;
use Tests\TestCase;

/**
 * Guards phpunit.xml's overrides. Inside the Docker containers the real
 * development Postgres/Redis/MinIO settings are present as environment
 * variables; if these assertions fail, the suite could be touching them.
 */
class TestEnvironmentIsolationTest extends TestCase
{
    public function test_suite_runs_on_the_dedicated_postgresql_test_database(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('carpet_platform_test', config('database.connections.pgsql.database'));
        $this->assertSame('carpet_platform_test', DB::selectOne('select current_database() as name')->name);
    }

    public function test_suite_never_touches_real_cache_queue_session_or_storage(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('local', config('filesystems.default'));
    }

    public function test_suite_never_sends_error_reports(): void
    {
        $this->assertNull(config('sentry.dsn'));
        $reports = RecordingSentryHttpClient::install($this->app);

        report(new RuntimeException('Reported without a DSN.'));

        $this->assertSame([], $reports->envelopes);
    }

    public function test_guard_refuses_a_non_test_database(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('carpet_platform');

        self::assertSafeTestDatabase('pgsql', 'carpet_platform');
    }
}
