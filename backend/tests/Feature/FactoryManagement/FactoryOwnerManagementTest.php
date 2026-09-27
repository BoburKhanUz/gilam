<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class FactoryOwnerManagementTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    public function test_view_and_update_owner_identity(): void
    {
        $factory = Factory::factory()->create();
        $owner = $factory->owner;

        $data = $this->assertApiSuccess($this->asSuperAdmin()->getJson("/api/v1/admin/factory-owners/{$owner->id}"));
        $this->assertSame($owner->id, $data['owner']['id']);
        $this->assertSame($factory->id, $data['factory']['id']);

        $data = $this->assertApiSuccess($this->asSuperAdmin()->patchJson("/api/v1/admin/factory-owners/{$owner->id}", [
            'first_name' => 'Dilshod', 'last_name' => 'Rahimov', 'phone' => '+998 93 555 44 33',
        ]));
        $this->assertSame('Dilshod Rahimov', $data['owner']['name']);
        $this->assertSame('+998935554433', $owner->fresh()->phone);

        $log = AuditLog::where('action', AuditAction::OWNER_UPDATED->value)->sole();
        $this->assertSame($factory->id, $log->factory_id);
        $this->assertArrayHasKey('phone', $log->metadata['changes']);
    }

    public function test_role_status_and_password_cannot_be_set_through_update(): void
    {
        $owner = Factory::factory()->create()->owner;

        $this->assertApiError($this->asSuperAdmin()->patchJson("/api/v1/admin/factory-owners/{$owner->id}", [
            'role' => 'super_admin', 'status' => 'active', 'password' => 'NewPass123',
        ]), 422)->assertJsonValidationErrors(['role', 'status', 'password'], 'errors');

        $this->assertSame('factory_owner', $owner->fresh()->role->value);
    }

    public function test_suspend_blocks_login_and_ends_sessions_then_activate_restores(): void
    {
        $owner = Factory::factory()->create()->owner;
        $token = $this->tokenFor($owner);

        $this->assertApiSuccess($this->asSuperAdmin()->postJson("/api/v1/admin/factory-owners/{$owner->id}/suspend", ['reason' => 'Fraud check']));
        $this->assertSame(UserStatus::SUSPENDED, $owner->fresh()->status);
        $this->assertSame(0, $owner->tokens()->count());

        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 401);

        $this->assertApiSuccess($this->asSuperAdmin()->postJson("/api/v1/admin/factory-owners/{$owner->id}/activate"));
        $this->assertSame(UserStatus::ACTIVE, $owner->fresh()->status);

        $this->assertSame(
            [AuditAction::OWNER_SUSPENDED->value, AuditAction::OWNER_ACTIVATED->value],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_reset_password_revokes_sessions_and_is_never_logged(): void
    {
        $owner = Factory::factory()->create()->owner;
        $this->tokenFor($owner);

        $this->assertApiError($this->asSuperAdmin()->postJson("/api/v1/admin/factory-owners/{$owner->id}/reset-password", ['password' => 'short']), 422);

        $this->assertApiSuccess($this->asSuperAdmin()->postJson("/api/v1/admin/factory-owners/{$owner->id}/reset-password", $this->validPassword('Reset12345')));

        $this->assertTrue(Hash::check('Reset12345', $owner->fresh()->password));
        $this->assertSame(0, $owner->tokens()->count());

        $log = AuditLog::where('action', AuditAction::OWNER_PASSWORD_RESET->value)->sole();
        $this->assertStringNotContainsString('Reset12345', json_encode($log->metadata));
        $this->assertStringNotContainsString('password', json_encode($log->metadata));
    }

    public function test_only_factory_owner_accounts_bind(): void
    {
        $customer = User::factory()->customer()->create();
        $admin = User::factory()->superAdmin()->create();

        $this->assertApiError($this->asSuperAdmin()->getJson("/api/v1/admin/factory-owners/{$customer->id}"), 404);
        $this->assertApiError($this->asSuperAdmin()->postJson("/api/v1/admin/factory-owners/{$admin->id}/suspend", ['reason' => 'nope']), 404);
        $this->assertApiError($this->asSuperAdmin()->getJson('/api/v1/admin/factory-owners/abc'), 404);
        $this->assertSame(UserStatus::ACTIVE, $admin->fresh()->status);
    }

    public function test_owners_cannot_manage_owners(): void
    {
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create()->owner;

        $this->assertApiError($this->asOwnerOf($factory)->postJson("/api/v1/admin/factory-owners/{$other->id}/suspend", ['reason' => 'x x x']), 403);
        $this->assertApiError($this->asOwnerOf($factory)->postJson("/api/v1/admin/factory-owners/{$factory->owner_id}/reset-password", $this->validPassword()), 403);
        $this->assertSame(UserStatus::ACTIVE, $other->fresh()->status);
    }
}
