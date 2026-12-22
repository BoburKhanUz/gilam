<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Phase 14, D5 (F5): X-Forwarded-For is believed only from the proxies
 * listed in TRUSTED_PROXIES; from anyone else it is ignored, so per-IP
 * limits and logs use the real peer address.
 */
class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const PROXY = '172.31.254.2';

    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_test/client', fn (Request $request) => response()->json([
            'ip' => $request->ip(), 'host' => $request->getHost(), 'secure' => $request->isSecure(),
        ]));
    }

    /** @param array<string, string> $headers */
    private function viaPeer(string $peer, array $headers = [], string $uri = '/_test/client'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $peer])->withHeaders($headers)->getJson($uri);
    }

    public function test_nothing_is_trusted_by_default(): void
    {
        $this->assertSame('', config('platform.trusted_proxies'), 'tests run with the default: no proxies');

        $this->viaPeer(self::PROXY, ['X-Forwarded-For' => '198.51.100.9', 'X-Forwarded-Proto' => 'https'])
            ->assertJson(['ip' => self::PROXY, 'secure' => false]);
    }

    public function test_a_configured_proxy_supplies_the_client_address_and_scheme(): void
    {
        config(['platform.trusted_proxies' => self::PROXY]);

        $this->viaPeer(self::PROXY, ['X-Forwarded-For' => '198.51.100.9', 'X-Forwarded-Proto' => 'https'])
            ->assertJson(['ip' => '198.51.100.9', 'secure' => true]);
    }

    public function test_only_the_address_the_trusted_proxy_saw_counts_not_what_the_client_prepended(): void
    {
        config(['platform.trusted_proxies' => self::PROXY]);

        $this->viaPeer(self::PROXY, ['X-Forwarded-For' => '10.9.9.9, 198.51.100.9'])->assertJson(['ip' => '198.51.100.9']);
    }

    public function test_anyone_else_cannot_spoof_the_address(): void
    {
        config(['platform.trusted_proxies' => self::PROXY]);

        $this->viaPeer('203.0.113.50', ['X-Forwarded-For' => '198.51.100.9', 'X-Forwarded-Proto' => 'https'])
            ->assertJson(['ip' => '203.0.113.50', 'secure' => false]);
    }

    public function test_a_hosting_provider_host_header_does_not_turn_on_trust(): void
    {
        // The framework would trust every caller for these hosts when no proxy is configured.
        foreach (['evil.on-forge.com', 'evil.on-vapor.com'] as $host) {
            $this->viaPeer('203.0.113.50', ['X-Forwarded-For' => '198.51.100.9'], "http://{$host}/_test/client")
                ->assertJson(['ip' => '203.0.113.50', 'host' => $host]);
        }
    }

    public function test_a_hosting_platform_environment_does_not_turn_on_trust(): void
    {
        // With no proxy configured the framework trusts every caller on the hosting platforms it detects.
        $spoofed = ['X-Forwarded-For' => '198.51.100.9'];

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50', 'FORGE_SERVER_ID' => '1'])->withHeaders($spoofed)
            ->getJson('http://evil.on-forge.com/_test/client')->assertJson(['ip' => '203.0.113.50']);

        $platforms = ['VAPOR_SSM_PATH' => ['/vapor', 'http://evil.on-vapor.com/_test/client'], 'LARAVEL_CLOUD' => ['1', '/_test/client']];
        foreach ($platforms as $variable => [$value, $uri]) {
            $_ENV[$variable] = $value;
            try {
                $this->viaPeer('203.0.113.50', $spoofed, $uri)->assertJson(['ip' => '203.0.113.50']);
            } finally {
                unset($_ENV[$variable]);
            }
        }
    }

    public function test_the_forwarded_host_and_port_are_never_trusted(): void
    {
        config(['platform.trusted_proxies' => self::PROXY]);

        $this->viaPeer(self::PROXY, ['X-Forwarded-For' => '198.51.100.9', 'X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Port' => '4443'])
            ->assertJson(['host' => 'localhost']);
    }

    public function test_cidr_ranges_are_supported(): void
    {
        config(['platform.trusted_proxies' => '10.0.0.0/8, 172.31.254.0/29']);

        $this->viaPeer('10.1.2.3', ['X-Forwarded-For' => '198.51.100.1'])->assertJson(['ip' => '198.51.100.1']);
        $this->viaPeer('172.31.254.6', ['X-Forwarded-For' => '198.51.100.2'])->assertJson(['ip' => '198.51.100.2']);
        $this->viaPeer('172.31.254.9', ['X-Forwarded-For' => '198.51.100.3'])->assertJson(['ip' => '172.31.254.9']);
    }

    public function test_per_ip_limits_use_the_real_address(): void
    {
        // Untrusted: rotating X-Forwarded-For does not escape the per-IP registration limit.
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])->withHeader('X-Forwarded-For', "198.51.100.{$i}")
                ->postJson('/api/v1/auth/register', [])->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])->withHeader('X-Forwarded-For', '198.51.100.99')
            ->postJson('/api/v1/auth/register', [])->assertStatus(429);

        // Behind the trusted proxy every browser has its own bucket.
        config(['platform.trusted_proxies' => self::PROXY]);
        for ($i = 0; $i < 8; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => self::PROXY])->withHeader('X-Forwarded-For', "198.51.100.{$i}")
                ->postJson('/api/v1/auth/register', [])->assertUnprocessable();
        }
    }

    public function test_the_setting_is_parsed_strictly(): void
    {
        $this->assertSame([], TrustConfiguredProxies::parse(''));
        $this->assertSame([], TrustConfiguredProxies::parse(null));
        $this->assertSame(['172.31.254.2'], TrustConfiguredProxies::parse('172.31.254.2'));
        $this->assertSame(['10.0.0.0/8', '192.168.1.1', '2001:db8::/32', '::1'], TrustConfiguredProxies::parse(' 10.0.0.0/8 ,192.168.1.1,, 2001:db8::/32, ::1 '));
        $this->assertSame(['0.0.0.0/0'], TrustConfiguredProxies::parse('0.0.0.0/0'), 'explicit, if unwise, is allowed');
        $this->assertSame(['fd00:1::/64', '2001:db8::/128'], TrustConfiguredProxies::parse('fd00:1::/64,2001:db8::/128'), 'IPv6 masks go up to 128');

        foreach (['*', '**', 'REMOTE_ADDR', 'proxy.local', '10.0.0.0/33', '2001:db8::/129', '10.0.0.0/', '10.0.0.0/x', '10.0.0.0/-1', '256.1.1.1', '10.0.0.1/8/8', '10.0.0.1, *'] as $bad) {
            try {
                TrustConfiguredProxies::parse($bad);
                $this->fail("accepted {$bad}");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('TRUSTED_PROXIES', $e->getMessage());
            }
        }
    }

    public function test_an_invalid_setting_fails_closed_with_an_error(): void
    {
        config(['platform.trusted_proxies' => '*']);

        $this->viaPeer(self::PROXY, ['X-Forwarded-For' => '198.51.100.9'])->assertStatus(500);
    }
}
