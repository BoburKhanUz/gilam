<?php

namespace Tests\Feature\Infrastructure;

use Tests\TestCase;

/**
 * Guards phpunit.xml's force="true" env overrides. Inside the Docker
 * containers the real Postgres/Redis/MinIO settings are present as
 * environment variables; if these assertions fail, the test suite is running
 * against development services and database-refreshing tests would wipe data.
 */
class TestEnvironmentIsolationTest extends TestCase
{
    public function test_suite_never_runs_against_real_services(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('local', config('filesystems.default'));
    }
}
