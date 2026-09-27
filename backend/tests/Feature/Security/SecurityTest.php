<?php

namespace Tests\Feature\Security;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_never_contain_password_hashes_or_tokens_of_the_user_record(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Aziz', 'phone' => '+998901112233', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ]);
        $user = User::sole();
        $me = $this->withToken($register->json('data.token.access_token'))->getJson('/api/v1/auth/me');

        foreach ([$register, $me] as $response) {
            $body = $response->getContent();
            $this->assertStringNotContainsString('secret123', $body);
            $this->assertStringNotContainsString($user->getRawOriginal('password'), $body);
            $this->assertStringNotContainsString('remember_token', $body);
            $this->assertStringNotContainsString('"password"', $body);
        }
    }

    public function test_role_and_status_are_not_mass_assignable(): void
    {
        $user = new User(['name' => 'X', 'role' => UserRole::SUPER_ADMIN, 'status' => 'active']);

        $this->assertNull($user->role);
        $this->assertNull($user->getAttribute('status'));
    }

    public function test_api_responses_carry_security_headers_and_request_id(): void
    {
        $response = $this->withHeader('X-Request-Id', 'client-trace-123')->getJson('/api/v1/auth/me');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Request-Id', 'client-trace-123');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_malformed_request_ids_are_replaced(): void
    {
        $response = $this->withHeader('X-Request-Id', "bad id\n<script>")->getJson('/api/v1/auth/me');

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $response->headers->get('X-Request-Id'));
    }

    public function test_security_log_records_auth_events_without_secrets(): void
    {
        $handler = new TestHandler;
        Log::channel('security')->getLogger()->setHandlers([$handler]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Aziz', 'phone' => '+998901112233', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ]);
        $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'wrong-pass-99']);
        $token = $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'secret123'])
            ->json('data.token.access_token');

        $messages = array_map(fn ($record) => $record->message, $handler->getRecords());
        $this->assertSame(['auth.registered', 'auth.login.failed', 'auth.login.succeeded'], $messages);

        $logged = json_encode(array_map(fn ($record) => $record->toArray(), $handler->getRecords()));
        foreach (['secret123', 'wrong-pass-99', '998901112233', explode('|', $token)[1]] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }
}
