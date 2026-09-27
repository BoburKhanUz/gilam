<?php

namespace Tests\Feature\Domain;

use App\Enums\Permission;
use App\Models\Factory;
use App\Models\User;
use App\Tenancy\FactoryMembershipResolver;
use Database\Factories\EmployeeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

/** The database-backed resolver (factories.owner_id, employees) — Decisions 1 and 2. */
class MembershipResolverTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    private function resolve(User $user)
    {
        return $this->app->make(FactoryMembershipResolver::class)->resolve($user);
    }

    public function test_owner_resolves_to_their_own_factory_with_full_rights(): void
    {
        $factory = Factory::factory()->create();

        $membership = $this->resolve($factory->owner);

        $this->assertSame($factory->id, $membership->factoryId);
        $this->assertTrue($membership->isOwner);
        $this->assertSame(Permission::cases(), $membership->effectivePermissions());
    }

    public function test_new_employee_has_zero_permissions(): void
    {
        $employee = $this->employeeOf(Factory::factory()->create());

        $membership = $this->resolve($employee->user);

        $this->assertSame($employee->factory_id, $membership->factoryId);
        $this->assertFalse($membership->isOwner);
        $this->assertSame([], $membership->effectivePermissions());
    }

    public function test_employees_get_exactly_their_explicit_grants(): void
    {
        $factory = Factory::factory()->create();
        $a = $this->employeeOf($factory, [Permission::ORDERS_VIEW, Permission::ORDERS_UPDATE, Permission::ORDERS_MEASURE]);
        $b = $this->employeeOf($factory, [Permission::PAYMENTS_VIEW, Permission::PAYMENTS_CREATE]);
        $c = $this->employeeOf($factory, [Permission::CUSTOMERS_VIEW, Permission::CUSTOMERS_UPDATE]);

        $this->assertSame([Permission::ORDERS_VIEW, Permission::ORDERS_UPDATE, Permission::ORDERS_MEASURE], $this->resolve($a->user)->effectivePermissions());
        $this->assertSame([Permission::PAYMENTS_VIEW, Permission::PAYMENTS_CREATE], $this->resolve($b->user)->effectivePermissions());
        $this->assertSame([Permission::CUSTOMERS_VIEW, Permission::CUSTOMERS_UPDATE], $this->resolve($c->user)->effectivePermissions());
    }

    public function test_employee_management_is_never_effective_for_an_employee(): void
    {
        $employee = $this->employeeOf(Factory::factory()->create(), [
            Permission::EMPLOYEES_CREATE, Permission::EMPLOYEES_UPDATE, Permission::EMPLOYEES_DELETE, Permission::ORDERS_VIEW,
        ]);

        $this->assertSame([Permission::ORDERS_VIEW], $this->resolve($employee->user)->effectivePermissions());
    }

    public function test_inactive_or_deleted_employees_have_no_membership(): void
    {
        $factory = Factory::factory()->create();
        $inactive = EmployeeFactory::new()->for($factory)->inactive()->create();
        $deleted = $this->employeeOf($factory);
        $deleted->delete();

        $this->assertNull($this->resolve($inactive->user));
        $this->assertNull($this->resolve($deleted->user));
    }

    public function test_suspended_or_deleted_factory_gives_nobody_access(): void
    {
        $suspended = Factory::factory()->suspended()->create();
        $suspendedEmployee = $this->employeeOf($suspended);
        $deleted = Factory::factory()->create();
        $deletedEmployee = $this->employeeOf($deleted);
        $deleted->delete();

        $this->assertNull($this->resolve($suspended->owner));
        $this->assertNull($this->resolve($suspendedEmployee->user));
        $this->assertNull($this->resolve($deleted->owner));
        $this->assertNull($this->resolve($deletedEmployee->user->fresh()));
    }

    public function test_customers_and_super_admins_have_no_factory_membership(): void
    {
        $this->assertNull($this->resolve(User::factory()->customer()->create()));
        $this->assertNull($this->resolve(User::factory()->superAdmin()->create()));
    }

    public function test_employee_permissions_reach_the_api(): void
    {
        $employee = $this->employeeOf(Factory::factory()->create(), [Permission::ORDERS_VIEW, Permission::ORDERS_MEASURE]);

        $data = $this->assertApiSuccess($this->withToken($this->tokenFor($employee->user))->getJson('/api/v1/organization/context'));

        $this->assertSame($employee->factory_id, $data['factory_id']);
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.measure'], $data['permissions']);
    }
}
