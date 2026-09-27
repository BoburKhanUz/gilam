<?php

namespace App\Support\Infrastructure;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class InfrastructureProbe
{
    public function checkDatabase(): void
    {
        DB::connection()->select('select 1');
    }

    public function redisInUse(): bool
    {
        return in_array('redis', [
            config('cache.default'),
            config('queue.default'),
            config('session.driver'),
        ], true);
    }

    public function checkRedis(): void
    {
        Redis::connection()->ping();
    }
}
