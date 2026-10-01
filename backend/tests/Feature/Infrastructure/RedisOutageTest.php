<?php

namespace Tests\Feature\Infrastructure;

use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\DependencyUnavailable;
use App\Models\Factory;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use RedisException;
use RuntimeException;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/**
 * Phase 15, QF6: with Redis unreachable every API request fails (rate
 * limits and cache live there); the client gets 503 `service_unavailable`
 * with Retry-After — never the host, the connection or a stack trace — and
 * the API works again as soon as Redis is back. /up keeps reporting it.
 */
class RedisOutageTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    /** Points the cache, the rate limiter and the queue at a Redis that is not there. */
    private function redisAt(string $host, int $port): void
    {
        foreach (['default', 'cache'] as $connection) {
            config(["database.redis.{$connection}.host" => $host, "database.redis.{$connection}.port" => $port]);
        }
        config(['cache.default' => 'redis', 'queue.default' => 'redis']);
        $this->app->forgetInstance('redis');
        Redis::clearResolvedInstances();
        $this->app['cache']->forgetDriver('redis');
        $this->limiterUses('redis');
    }

    private function redisBack(): void
    {
        config(['cache.default' => 'array', 'queue.default' => 'sync']);
        $this->limiterUses('array');
    }

    /** The limiters stay registered; only the store behind them changes. */
    private function limiterUses(string $store): void
    {
        $repository = $this->app['cache']->store($store);
        (fn () => $this->cache = $repository)->call($this->app->make(RateLimiter::class));
    }

    private function assertServiceUnavailable(TestResponse $response, string $host): void
    {
        $response->assertStatus(503)->assertHeader('Retry-After', '30')
            ->assertJsonPath('success', false)->assertJsonPath('code', DependencyUnavailable::SERVICE);
        $body = (string) $response->getContent();
        foreach ([$host, 'Redis', 'redis', 'Connection refused', 'getaddrinfo', '/var/www', 'vendor/', '"debug"'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
    }

    public function test_public_sign_in_and_authenticated_requests_answer_503_while_redis_is_down(): void
    {
        $factory = Factory::factory()->create();
        $client = $this->asOwnerOf($factory);
        $this->redisAt('127.0.0.1', 1);

        $this->assertServiceUnavailable($this->getJson('/api/v1/factories'), '127.0.0.1');
        $this->assertServiceUnavailable($client->getJson('/api/v1/organization/orders'), '127.0.0.1');
        $this->assertServiceUnavailable($this->postJson('/api/v1/auth/login', ['login' => 'owner@x.uz', 'password' => 'secret', 'device_name' => 't']), '127.0.0.1');

        $this->redisBack();
        $client->getJson('/api/v1/organization/orders')->assertOk();
        $this->getJson('/api/v1/factories')->assertOk();
    }

    public function test_an_unresolvable_redis_host_is_never_named_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        $this->redisAt('redis-qa-unreachable.invalid', 6379);

        $this->assertServiceUnavailable($this->getJson('/api/v1/factories'), 'redis-qa-unreachable');
    }

    public function test_health_still_reports_redis_as_down(): void
    {
        $this->redisAt('127.0.0.1', 1);

        $this->assertGreaterThanOrEqual(500, $this->get('/up')->getStatusCode());
    }

    public function test_only_redis_connection_failures_become_503(): void
    {
        $render = fn (\Throwable $e) => (new ApiExceptionRenderer)($e)?->getStatusCode();

        $this->assertSame(503, $render(new RedisException('Connection refused')));
        $this->assertSame(503, $render(new RuntimeException('wrapped', 0, new RedisException('read error on connection'))));
        $this->assertSame(503, $render(DependencyUnavailable::storage()));
        $this->assertSame(500, $render(new RuntimeException('Something else broke')));
        $this->assertSame(500, $render(new QueryException('pgsql', 'select 1', [], new RuntimeException('SQLSTATE[08006] database down'))));
        $this->assertTrue(ApiExceptionRenderer::isCacheOutage(new RuntimeException('x', 0, new RedisException('x'))));
        $this->assertFalse(ApiExceptionRenderer::isCacheOutage(new RuntimeException('x')));
    }
}
