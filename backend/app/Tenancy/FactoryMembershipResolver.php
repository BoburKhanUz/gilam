<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\User;

/**
 * The single source of "which factory does this user act for, and with what
 * permissions". Swapping the implementation is how the tenant model evolves
 * (Phase 3: database-backed; later: other isolation strategies) without
 * touching controllers, policies or queries.
 */
interface FactoryMembershipResolver
{
    public function resolve(User $user): ?FactoryMembership;
}
