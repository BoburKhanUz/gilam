<?php

namespace Tests\Feature\Auth;

use App\Events\Auth\PasswordChanged;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['phone' => '+998901112233', 'password' => 'secret123']);
    }

    private function change(string $token, array $payload)
    {
        return $this->withToken($token)->postJson('/api/v1/auth/change-password', $payload);
    }

    public function test_password_change_keeps_this_session_and_signs_out_other_devices(): void
    {
        Event::fake([PasswordChanged::class]);
        $current = $this->tokenFor($this->user, 'current');
        $other = $this->tokenFor($this->user, 'other');

        $this->assertApiSuccess($this->change($current, [
            'current_password' => 'secret123',
            'password' => 'n3w-password',
            'password_confirmation' => 'n3w-password',
        ]));

        $this->assertTrue(Hash::check('n3w-password', $this->user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'other']);
        Event::assertDispatched(PasswordChanged::class, fn (PasswordChanged $e) => $e->revokedTokens === 1);

        $this->forgetAuthenticatedUser();
        $this->withToken($current)->getJson('/api/v1/auth/me')->assertOk();
        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($other)->getJson('/api/v1/auth/me'), 401);
    }

    public function test_old_password_stops_working_and_new_one_works(): void
    {
        $this->change($this->tokenFor($this->user), [
            'current_password' => 'secret123',
            'password' => 'n3w-password',
            'password_confirmation' => 'n3w-password',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'secret123'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'n3w-password'])->assertOk();
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $this->assertApiError($this->change($this->tokenFor($this->user), [
            'current_password' => 'not-my-password1',
            'password' => 'n3w-password',
            'password_confirmation' => 'n3w-password',
        ]), 422)->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('secret123', $this->user->fresh()->password));
    }

    public function test_new_password_must_differ_be_confirmed_and_strong(): void
    {
        $token = $this->tokenFor($this->user);

        foreach ([
            ['password' => 'secret123', 'password_confirmation' => 'secret123'],
            ['password' => 'n3w-password', 'password_confirmation' => 'other-pass1'],
            ['password' => 'short1', 'password_confirmation' => 'short1'],
        ] as $payload) {
            $this->assertApiError($this->change($token, ['current_password' => 'secret123', ...$payload]), 422)
                ->assertJsonValidationErrors('password');
        }
    }

    public function test_requires_authentication(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/change-password', []), 401);
    }
}
