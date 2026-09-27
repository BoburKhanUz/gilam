<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\User;

/**
 * Bound until the Factory domain exists (Phase 3): no factories exist yet,
 * so nobody has a membership and organization endpoints correctly deny access.
 */
final class NullFactoryMembershipResolver implements FactoryMembershipResolver
{
    public function resolve(User $user): ?FactoryMembership
    {
        return null;
    }
}
