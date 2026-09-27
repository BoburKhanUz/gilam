<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Every error status uses the same envelope, and nothing internal leaks. */
class ErrorContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/v1/_probe')->group(function () {
            Route::get('crash', fn () => throw new RuntimeException(
                'SQLSTATE[08006] connection to "postgres" failed for user carpet_platform password=hunter2 at /var/www/html/app/Secret.php'
            ));
            Route::get('missing-model', fn () => User::findOrFail(999_999));
        });
    }

    public function test_401_unauthenticated(): void
    {
        $this->assertApiError($this->getJson('/api/v1/auth/me'), 401)->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_403_forbidden(): void
    {
        $token = $this->tokenFor(User::factory()->customer()->create());

        $this->assertApiError($this->withToken($token)->getJson('/api/v1/admin/permissions'), 403);
    }

    public function test_404_unknown_route_and_missing_model_do_not_leak_internals(): void
    {
        $this->assertApiError($this->getJson('/api/v1/does-not-exist'), 404)->assertJsonPath('message', 'Resource not found.');

        $response = $this->assertApiError($this->getJson('/api/v1/_probe/missing-model'), 404);
        $this->assertStringNotContainsString('App\\\\Models', $response->getContent());
        $this->assertStringNotContainsString('User', $response->json('message'));
    }

    public function test_405_method_not_allowed(): void
    {
        $this->assertApiError($this->deleteJson('/api/v1/auth/me'), 405);
    }

    public function test_422_validation_errors_are_keyed_by_field(): void
    {
        $response = $this->assertApiError($this->postJson('/api/v1/auth/login', []), 422);

        $this->assertIsArray($response->json('errors.login'));
        $this->assertIsString($response->json('errors.login.0'));
    }

    public function test_429_too_many_requests(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/register', []);
        }

        $this->assertApiError($this->postJson('/api/v1/auth/register', []), 429)->assertHeader('Retry-After');
    }

    public function test_500_in_production_mode_exposes_nothing_internal(): void
    {
        config(['app.debug' => false]);

        $response = $this->assertApiError($this->getJson('/api/v1/_probe/crash'), 500)->assertJsonPath('message', 'Server error.');

        $this->assertArrayNotHasKey('debug', $response->json());
        foreach (['SQLSTATE', 'postgres', 'hunter2', 'password', '/var/www', '.php', 'RuntimeException', 'trace'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
    }

    public function test_500_includes_debug_details_only_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);

        $response = $this->assertApiError($this->getJson('/api/v1/_probe/crash'), 500);

        $this->assertSame(RuntimeException::class, $response->json('debug.exception'));
    }

    public function test_api_responds_with_json_even_without_an_accept_header(): void
    {
        $response = $this->get('/api/v1/auth/me');

        $response->assertStatus(401)->assertHeader('Content-Type', 'application/json');
        $this->assertApiError($response, 401);
    }
}
