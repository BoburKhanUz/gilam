<?php

namespace Tests\Feature\Infrastructure;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_is_ok_when_dependencies_are_reachable(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_health_endpoint_fails_when_database_is_unreachable(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.host' => '127.0.0.1',
            'database.connections.pgsql.port' => 1,
        ]);
        DB::purge('pgsql');

        $this->get('/up')->assertServerError();
    }

    public function test_health_endpoint_fails_when_redis_backs_the_cache_and_is_unreachable(): void
    {
        $this->pointRedisAtClosedPort();
        config(['cache.default' => 'redis']);

        $this->get('/up')->assertServerError();
    }

    public function test_health_endpoint_ignores_redis_when_nothing_is_configured_to_use_it(): void
    {
        $this->pointRedisAtClosedPort();

        $this->get('/up')->assertOk();
    }

    private function pointRedisAtClosedPort(): void
    {
        config([
            'database.redis.default.host' => '127.0.0.1',
            'database.redis.default.port' => 1,
        ]);
        Redis::purge('default');
    }
}
