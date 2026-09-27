<?php

namespace Tests\Support;

use App\Models\User;
use App\Tenancy\FactoryMembership;
use App\Tenancy\FactoryMembershipResolver;

final class FakeFactoryMembershipResolver implements FactoryMembershipResolver
{
    /** @var array<int, FactoryMembership> */
    private array $memberships = [];

    public function add(FactoryMembership $membership): void
    {
        $this->memberships[$membership->userId] = $membership;
    }

    public function resolve(User $user): ?FactoryMembership
    {
        return $this->memberships[$user->getKey()] ?? null;
    }
}
