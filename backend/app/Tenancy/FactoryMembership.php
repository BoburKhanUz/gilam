<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\Permission;

/**
 * A user's membership in one factory (tenant), resolved server-side from
 * authenticated relationships — never from client-supplied ids.
 */
final readonly class FactoryMembership
{
    /** @param list<Permission> $grantedPermissions employee grants; ignored for the owner */
    public function __construct(
        public int $userId,
        public int $factoryId,
        public bool $isOwner,
        public array $grantedPermissions = [],
    ) {}

    public function allows(Permission $permission): bool
    {
        if ($this->isOwner) {
            return true;
        }

        return ! $permission->isOwnerOnly() && in_array($permission, $this->grantedPermissions, true);
    }

    /** @return list<Permission> */
    public function effectivePermissions(): array
    {
        return array_values(array_filter(Permission::cases(), $this->allows(...)));
    }
}
