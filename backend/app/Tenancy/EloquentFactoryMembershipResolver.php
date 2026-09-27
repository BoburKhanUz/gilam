<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\User;

/**
 * Resolves the tenant from authenticated relationships only:
 *   FACTORY_OWNER -> the non-deleted factory whose owner_id is the user
 *   EMPLOYEE      -> the user's active, non-deleted employment
 * A suspended or soft-deleted factory yields no membership (access denied).
 */
final class EloquentFactoryMembershipResolver implements FactoryMembershipResolver
{
    public function resolve(User $user): ?FactoryMembership
    {
        return match ($user->role) {
            UserRole::FACTORY_OWNER => $this->forOwner($user),
            UserRole::EMPLOYEE => $this->forEmployee($user),
            default => null,
        };
    }

    private function forOwner(User $user): ?FactoryMembership
    {
        $factory = Factory::query()->where('owner_id', $user->id)->first();

        if ($factory === null || ! $factory->isActive()) {
            return null;
        }

        return new FactoryMembership($user->id, $factory->id, isOwner: true);
    }

    private function forEmployee(User $user): ?FactoryMembership
    {
        $employee = Employee::withoutGlobalScope('factory')
            ->with(['factory', 'permissions'])
            ->where('user_id', $user->id)
            ->first();

        if ($employee === null || ! $employee->isActive() || $employee->factory === null || ! $employee->factory->isActive()) {
            return null;
        }

        return new FactoryMembership($user->id, $employee->factory_id, isOwner: false, grantedPermissions: $employee->grantedPermissions());
    }
}
