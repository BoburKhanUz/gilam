<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_login_attempts_for_one_account_are_throttled(): void
    {
        User::factory()->create(['phone' => '+998901112233', 'password' => 'secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => "wrong-pass{$i}"])->assertUnauthorized();
        }

        $response = $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'secret123']);

        $this->assertApiError($response, 429);
        $response->assertHeader('Retry-After');
    }

    public function test_reformatting_the_phone_does_not_bypass_the_limit(): void
    {
        foreach (['+998901112233', '+998 90 111 22 33', '00998901112233', '+998(90)1112233', '+998-90-111-22-33'] as $login) {
            $this->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'wrong-pass1'])->assertUnauthorized();
        }

        $this->assertApiError($this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'x']), 429);
    }

    public function test_one_throttled_account_does_not_lock_out_others_behind_the_same_ip(): void
    {
        User::factory()->create(['phone' => '+998907777777', 'password' => 'secret123']);

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'wrong-pass1']);
        }

        $this->postJson('/api/v1/auth/login', ['login' => '+998907777777', 'password' => 'secret123'])->assertOk();
    }

    public function test_registration_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/register', [])->assertUnprocessable();
        }

        $this->assertApiError($this->postJson('/api/v1/auth/register', []), 429);
    }

    public function test_password_change_is_throttled_per_user(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $token = $this->tokenFor($user);

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)->postJson('/api/v1/auth/change-password', ['current_password' => 'wrong-pass1'])->assertUnprocessable();
        }

        $this->assertApiError($this->withToken($token)->postJson('/api/v1/auth/change-password', []), 429);
    }

    public function test_normal_authenticated_usage_is_not_throttled(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        }
    }

    /** API_RATE_LIMIT_PER_USER: the end-to-end suite raises it (frontend/e2e/run-isolated.sh). */
    public function test_a_test_environment_can_set_the_allowance_per_user(): void
    {
        config(['platform.rate_limits.api_per_user' => '3']);
        $token = $this->tokenFor(User::factory()->create());

        for ($i = 0; $i < 3; $i++) {
            $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        }
        $this->assertApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 429);
    }

    public function test_an_allowance_that_is_not_a_positive_number_keeps_120(): void
    {
        foreach (['0', '-5', 'many'] as $value) {
            config(['platform.rate_limits.api_per_user' => $value]);
            $this->forgetAuthenticatedUser();
            $token = $this->tokenFor(User::factory()->create());

            for ($i = 0; $i < 120; $i++) {
                $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
            }
            $this->assertApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 429);
        }
    }
}
