<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET /auth/me and POST /auth/logout */
class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_retrieves_only_their_own_profile(): void
    {
        $user = User::factory()->create();
        User::factory()->create();

        $data = $this->assertApiSuccess($this->withToken($this->tokenFor($user))->getJson('/api/v1/auth/me'));

        $this->assertSame($user->id, $data['user']['id']);
        $this->assertSame(
            ['id', 'name', 'phone', 'email', 'role', 'status', 'phone_verified_at', 'email_verified_at', 'created_at'],
            array_keys($data['user']),
        );
    }

    public function test_me_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/auth/me'), 401);
        $this->assertApiError($this->withToken('1|cp_not-a-real-token')->getJson('/api/v1/auth/me'), 401);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $phoneToken = $this->tokenFor($user, 'phone');
        $tabletToken = $this->tokenFor($user, 'tablet');

        $this->assertApiSuccess($this->withToken($phoneToken)->postJson('/api/v1/auth/logout'));
        $this->forgetAuthenticatedUser();

        $this->assertApiError($this->withToken($phoneToken)->getJson('/api/v1/auth/me'), 401);
        $this->forgetAuthenticatedUser();
        $this->withToken($tabletToken)->getJson('/api/v1/auth/me')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'phone']);
    }

    public function test_logout_requires_authentication(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/logout'), 401);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->travel(config('platform.auth.token_ttl_minutes') + 1)->minutes();

        $this->assertApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 401);
    }

    public function test_suspending_a_user_blocks_their_existing_tokens(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->forceFill(['status' => 'suspended'])->save();

        $this->assertApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 403)
            ->assertJsonPath('message', 'Your account is suspended.');
    }
}
