<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Domain\Subscriptions\Entitlements;
use App\Enums\Permission;
use App\Models\User;
use LogicException;

/**
 * Request-scoped holder of the current factory membership, set once by the
 * `tenant` middleware (ResolveFactoryContext). Tenant-scoped code reads the
 * factory id from here and nowhere else.
 */
final class TenantContext
{
    private ?FactoryMembership $membership = null;

    private ?Entitlements $entitlements = null;

    public function set(FactoryMembership $membership): void
    {
        $this->membership = $membership;
        $this->entitlements = null;
    }

    /** The subscription entitlements resolved for this request (SubscriptionEntitlements). */
    public function entitlements(): ?Entitlements
    {
        return $this->entitlements;
    }

    public function rememberEntitlements(Entitlements $entitlements): void
    {
        $this->entitlements = $entitlements;
    }

    public function membership(): ?FactoryMembership
    {
        return $this->membership;
    }

    public function hasFactory(): bool
    {
        return $this->membership !== null;
    }

    /** @throws LogicException when tenant-scoped code runs outside a tenant context — a programming error */
    public function factoryId(): int
    {
        return $this->membership?->factoryId
            ?? throw new LogicException('No factory context: route is missing the `tenant` middleware.');
    }

    /** False unless $user is the member this context was resolved for. */
    public function allows(User $user, Permission $permission): bool
    {
        return $this->membership !== null
            && $this->membership->userId === $user->getKey()
            && $this->membership->allows($permission);
    }
}
