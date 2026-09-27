<?php

namespace App\Listeners;

use App\Support\Infrastructure\InfrastructureProbe;
use Illuminate\Foundation\Events\DiagnosingHealth;

/**
 * Makes GET /up fail (HTTP 500) when a dependency every request needs is down,
 * so container/load-balancer health checks reflect real readiness.
 */
class CheckCriticalDependencies
{
    public function __construct(private readonly InfrastructureProbe $probe) {}

    public function handle(DiagnosingHealth $event): void
    {
        $this->probe->checkDatabase();

        if ($this->probe->redisInUse()) {
            $this->probe->checkRedis();
        }
    }
}
