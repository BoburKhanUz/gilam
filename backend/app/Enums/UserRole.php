<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Account types. Mutually exclusive: every user has exactly one role.
 * Never accept a role from client input — roles are assigned server-side.
 */
enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case FACTORY_OWNER = 'factory_owner';
    case EMPLOYEE = 'employee';
    case CUSTOMER = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::FACTORY_OWNER => 'Factory Owner',
            self::EMPLOYEE => 'Employee',
            self::CUSTOMER => 'Customer',
        };
    }

    /** Roles that act inside a factory (tenant) context. */
    public function isOrganizationMember(): bool
    {
        return $this === self::FACTORY_OWNER || $this === self::EMPLOYEE;
    }
}
