<?php

namespace App\Jobs\Infrastructure;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    public static function cacheKey(string $token): string
    {
        return "infra:queue-heartbeat:{$token}";
    }

    public function handle(): void
    {
        Cache::put(self::cacheKey($this->token), true, now()->addMinutes(5));
    }
}
