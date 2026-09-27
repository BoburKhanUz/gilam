<?php

namespace Tests\Feature\Authorization;

use App\Enums\Permission;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Which roles may reach which API surface (enforced server-side by middleware). */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_reaches_admin_endpoints(): void
    {
        $data = $this->assertApiSuccess(
            $this->withToken($this->tokenFor(User::factory()->superAdmin()->create()))->getJson('/api/v1/admin/permissions')
        );

        $this->assertCount(count(Permission::cases()), $data['permissions']);
    }

    public function test_factory_owner_cannot_access_super_admin_endpoints(): void
    {
        $owner = User::factory()->factoryOwner()->create();
        $this->givenMembership($owner, factoryId: 1, isOwner: true);

        $this->assertApiError($this->withToken($this->tokenFor($owner))->getJson('/api/v1/admin/permissions'), 403);
    }

    public function test_employee_cannot_access_super_admin_endpoints(): void
    {
        $employee = User::factory()->employee()->create();
        $this->givenMembership($employee, factoryId: 1, isOwner: false, permissions: Permission::cases());

        $this->assertApiError($this->withToken($this->tokenFor($employee))->getJson('/api/v1/admin/permissions'), 403);
    }

    public function test_customer_cannot_access_admin_or_organization_endpoints(): void
    {
        $token = $this->tokenFor(User::factory()->customer()->create());

        $this->assertApiError($this->withToken($token)->getJson('/api/v1/admin/permissions'), 403);
        $this->assertApiError($this->withToken($token)->getJson('/api/v1/organization/context'), 403);
    }

    public function test_super_admin_does_not_act_inside_a_factory_context(): void
    {
        $token = $this->tokenFor(User::factory()->superAdmin()->create());

        $this->assertApiError($this->withToken($token)->getJson('/api/v1/organization/context'), 403);
    }

    public function test_guests_get_401_not_403(): void
    {
        $this->assertApiError($this->getJson('/api/v1/admin/permissions'), 401);
        $this->assertApiError($this->getJson('/api/v1/organization/context'), 401);
    }

    public function test_owner_context_has_every_permission_for_their_factory(): void
    {
        $factoryId = Factory::factory()->create()->id; // the context names this factory
        $owner = User::factory()->factoryOwner()->create();
        $this->givenMembership($owner, factoryId: $factoryId, isOwner: true);

        $data = $this->assertApiSuccess($this->withToken($this->tokenFor($owner))->getJson('/api/v1/organization/context'));

        $this->assertSame($factoryId, $data['factory_id']);
        $this->assertTrue($data['is_owner']);
        $this->assertEqualsCanonicalizing(array_column(Permission::cases(), 'value'), $data['permissions']);
    }

    public function test_employee_context_has_only_granted_non_owner_permissions(): void
    {
        $factoryId = Factory::factory()->create()->id; // the context names this factory
        $employee = User::factory()->employee()->create();
        $this->givenMembership($employee, factoryId: $factoryId, isOwner: false, permissions: [
            Permission::ORDERS_VIEW,
            Permission::ORDERS_MEASURE,
            Permission::EMPLOYEES_CREATE, // owner-only: must never take effect
        ]);

        $data = $this->assertApiSuccess($this->withToken($this->tokenFor($employee))->getJson('/api/v1/organization/context'));

        $this->assertFalse($data['is_owner']);
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.measure'], $data['permissions']);
    }

    public function test_organization_user_without_membership_is_denied(): void
    {
        $token = $this->tokenFor(User::factory()->factoryOwner()->create());

        $this->assertApiError($this->withToken($token)->getJson('/api/v1/organization/context'), 403)
            ->assertJsonPath('message', 'You do not have an active factory membership.');
    }

    public function test_client_supplied_factory_ids_are_ignored(): void
    {
        $factoryId = Factory::factory()->create()->id; // the context names this factory
        $owner = User::factory()->factoryOwner()->create();
        $this->givenMembership($owner, factoryId: $factoryId, isOwner: true);

        $response = $this->withToken($this->tokenFor($owner))
            ->withHeader('X-Factory-Id', '99')
            ->getJson('/api/v1/organization/context?factory_id=99');

        $this->assertSame($factoryId, $this->assertApiSuccess($response)['factory_id']);
    }
}
