<?php

namespace Tests\Unit\Tenancy;

use App\Enums\Permission;
use App\Tenancy\FactoryMembership;
use PHPUnit\Framework\TestCase;

class FactoryMembershipTest extends TestCase
{
    public function test_owner_is_allowed_every_permission(): void
    {
        $owner = new FactoryMembership(userId: 1, factoryId: 1, isOwner: true);

        $this->assertSame(Permission::cases(), $owner->effectivePermissions());
    }

    public function test_employee_gets_only_grants_and_never_owner_only_permissions(): void
    {
        $employee = new FactoryMembership(1, 1, false, [Permission::ORDERS_VIEW, Permission::EMPLOYEES_DELETE]);

        $this->assertTrue($employee->allows(Permission::ORDERS_VIEW));
        $this->assertFalse($employee->allows(Permission::ORDERS_CREATE));
        $this->assertFalse($employee->allows(Permission::EMPLOYEES_DELETE));
        $this->assertSame([Permission::ORDERS_VIEW], $employee->effectivePermissions());
    }

    public function test_employee_without_grants_has_no_permissions(): void
    {
        $this->assertSame([], (new FactoryMembership(1, 1, false))->effectivePermissions());
    }
}
