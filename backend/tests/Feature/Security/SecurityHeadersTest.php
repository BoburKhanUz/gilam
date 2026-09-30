<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 14, D8 (F8) and D2 (F2): every response — API, health check,
 * errors, throttling — carries the full header set; browsers may call the
 * API cross-origin only from the configured origins, never with credentials.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private const REQUIRED = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
    ];

    private function assertSecurityHeaders(TestResponse $response, string $case): void
    {
        foreach (self::REQUIRED as $name => $value) {
            $this->assertSame($value, $response->headers->get($name), "{$case}: {$name}");
        }
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), "{$case}: Cache-Control");
        $this->assertFalse($response->headers->has('X-Powered-By'), "{$case}: X-Powered-By");
    }

    public function test_the_middleware_sets_exactly_the_approved_set(): void
    {
        $this->assertEquals([...self::REQUIRED, 'Cache-Control' => 'no-store, private'], SecurityHeaders::HEADERS);
    }

    public function test_every_kind_of_response_carries_the_headers(): void
    {
        $token = $this->tokenFor(User::factory()->create(['password' => 'secret123']));

        $cases = [
            '200 authenticated' => $this->withToken($token)->getJson('/api/v1/auth/me'),
            '200 public' => $this->getJson('/api/v1/factories'),
            '401' => $this->withoutToken()->getJson('/api/v1/auth/me'),
            '403' => $this->withToken($token)->getJson('/api/v1/admin/dashboard'),
            '404 unknown route' => $this->getJson('/api/v1/nothing-here'),
            '404 outside the api' => $this->get('/wp-login.php'),
            '404 malformed id' => $this->getJson('/api/v1/factories/abc'),
            '405' => $this->deleteJson('/api/v1/factories'),
            '422' => $this->postJson('/api/v1/auth/register', []),
            'health check' => $this->get('/up'),
        ];
        $this->withoutToken();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => '+998901112299', 'password' => "wrong-pass{$i}"]);
        }
        $cases['429'] = $this->postJson('/api/v1/auth/login', ['login' => '+998901112299', 'password' => 'x']);
        $cases['429']->assertStatus(429);

        foreach ($cases as $case => $response) {
            $this->assertSecurityHeaders($response, $case);
        }
    }

    public function test_error_responses_expose_no_internals(): void
    {
        foreach ([$this->getJson('/api/v1/factories/99999999999999999999'), $this->getJson('/api/v1/nothing-here')] as $response) {
            $body = $response->getContent();
            foreach (['SQLSTATE', 'vendor/', '/var/www', 'Illuminate\\', 'pgsql', 'exception', 'trace'] as $leak) {
                $this->assertStringNotContainsString($leak, $body);
            }
        }
    }

    public function test_cross_origin_access_is_off_by_default(): void
    {
        $this->assertSame([], config('cors.allowed_origins'));

        $preflight = $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        $this->assertFalse($preflight->headers->has('Access-Control-Allow-Origin'));

        $simple = $this->withHeader('Origin', 'https://evil.example')->getJson('/api/v1/factories');
        $simple->assertOk();
        $this->assertFalse($simple->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_only_configured_origins_are_allowed_and_never_with_credentials(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:8099']]);

        $allowed = $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => 'http://localhost:8099', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);
        $this->assertSame('http://localhost:8099', $allowed->headers->get('Access-Control-Allow-Origin'));
        $this->assertFalse($allowed->headers->has('Access-Control-Allow-Credentials'));
        $this->assertStringContainsStringIgnoringCase('authorization', (string) $allowed->headers->get('Access-Control-Allow-Headers'));

        foreach (['https://evil.example', 'http://localhost:8098', 'http://localhost:8099.evil.example', 'null'] as $origin) {
            $refused = $this->call('OPTIONS', '/api/v1/auth/login', server: [
                'HTTP_ORIGIN' => $origin, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            ]);
            $this->assertNotSame($origin, $refused->headers->get('Access-Control-Allow-Origin'), $origin);
            $this->assertNotSame('*', $refused->headers->get('Access-Control-Allow-Origin'), $origin);
        }

        $actual = $this->withHeader('Origin', 'http://localhost:8099')->getJson('/api/v1/factories');
        $this->assertSame('http://localhost:8099', $actual->headers->get('Access-Control-Allow-Origin'));
        $this->assertStringContainsString('X-Request-Id', (string) $actual->headers->get('Access-Control-Expose-Headers'));
    }

    public function test_the_cors_configuration_reads_a_comma_separated_list_and_never_a_wildcard(): void
    {
        $config = require base_path('config/cors.php');

        $this->assertSame(['api/*'], $config['paths']);
        $this->assertFalse($config['supports_credentials']);
        $this->assertSame([], $config['allowed_origins_patterns']);
        $this->assertNotContains('*', $config['allowed_methods']);
        $this->assertNotContains('*', $config['allowed_headers']);

        $this->withEnvironment('CORS_ALLOWED_ORIGINS', ' http://localhost:8099 , ,https://admin.example ', function () {
            $config = require base_path('config/cors.php');
            $this->assertSame(['http://localhost:8099', 'https://admin.example'], $config['allowed_origins']);
        });
    }

    private function withEnvironment(string $name, string $value, callable $callback): void
    {
        $previous = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv("{$name}={$value}");
        try {
            $callback();
        } finally {
            [$env, $server, $put] = $previous;
            if ($env === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $env;
            }
            if ($server === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $server;
            }
            putenv($put === false ? $name : "{$name}={$put}");
        }
    }
}
