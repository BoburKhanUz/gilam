<?php

namespace Tests\Feature\Authorization;

use App\Enums\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Tenancy\FactoryMembership;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The permission pipeline later phases build on: route -> tenant middleware ->
 * TenantContext -> Gate. A probe route stands in for Phase 3+ endpoints.
 */
class PermissionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'active', 'role:factory_owner,employee', 'tenant'])
            ->prefix('api/v1/organization/_probe')
            ->group(function () {
                Route::get('orders', fn () => ApiResponse::success())->middleware('can:orders.view');
                Route::post('employees', fn () => ApiResponse::success())->middleware('can:employees.create');
            });
    }

    public function test_employee_with_permission_is_allowed(): void
    {
        $employee = User::factory()->employee()->create();
        $this->givenMembership($employee, 1, isOwner: false, permissions: [Permission::ORDERS_VIEW]);

        $this->assertApiSuccess($this->withToken($this->tokenFor($employee))->getJson('/api/v1/organization/_probe/orders'));
    }

    public function test_employee_without_permission_is_forbidden(): void
    {
        $employee = User::factory()->employee()->create();
        $this->givenMembership($employee, 1, isOwner: false, permissions: [Permission::PAYMENTS_VIEW]);

        $this->assertApiError($this->withToken($this->tokenFor($employee))->getJson('/api/v1/organization/_probe/orders'), 403);
    }

    public function test_employee_can_never_create_employees_even_if_granted(): void
    {
        $employee = User::factory()->employee()->create();
        $this->givenMembership($employee, 1, isOwner: false, permissions: Permission::cases());

        $this->assertApiError($this->withToken($this->tokenFor($employee))->postJson('/api/v1/organization/_probe/employees'), 403);
    }

    public function test_owner_has_all_employee_capabilities_and_employee_management(): void
    {
        $owner = User::factory()->factoryOwner()->create();
        $this->givenMembership($owner, 1, isOwner: true);
        $token = $this->tokenFor($owner);

        $this->assertApiSuccess($this->withToken($token)->getJson('/api/v1/organization/_probe/orders'));
        $this->assertApiSuccess($this->withToken($token)->postJson('/api/v1/organization/_probe/employees'));
    }

    public function test_gate_answers_every_permission_by_role(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $customer = User::factory()->customer()->create();
        $owner = User::factory()->factoryOwner()->create();
        $this->app->make(TenantContext::class)->set(new FactoryMembership($owner->id, 1, true));

        foreach (Permission::cases() as $permission) {
            $this->assertTrue(Gate::forUser($superAdmin)->allows($permission->value), "super admin: {$permission->value}");
            $this->assertTrue(Gate::forUser($owner)->allows($permission->value), "owner: {$permission->value}");
            $this->assertFalse(Gate::forUser($customer)->allows($permission->value), "customer: {$permission->value}");
        }
    }

    public function test_a_tenant_context_only_authorizes_the_member_it_was_resolved_for(): void
    {
        $owner = User::factory()->factoryOwner()->create();
        $otherOwner = User::factory()->factoryOwner()->create();
        $this->app->make(TenantContext::class)->set(new FactoryMembership($owner->id, 1, true));

        $this->assertTrue(Gate::forUser($owner)->allows('orders.view'));
        $this->assertFalse(Gate::forUser($otherOwner)->allows('orders.view'));
    }

    public function test_no_permission_without_a_tenant_context(): void
    {
        $owner = User::factory()->factoryOwner()->create();

        $this->assertFalse(Gate::forUser($owner)->allows('orders.view'));
    }

    public function test_unknown_abilities_are_not_granted_by_the_permission_system(): void
    {
        $owner = User::factory()->factoryOwner()->create();
        $this->app->make(TenantContext::class)->set(new FactoryMembership($owner->id, 1, true));

        $this->assertFalse(Gate::forUser($owner)->allows('orders.delete-everything'));
    }
}
