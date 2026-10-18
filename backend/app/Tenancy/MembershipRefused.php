<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Enums\EmployeeStatus;
use App\Enums\FactoryStatus;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The 403 for factory staff without an active membership. A suspended
 * factory adds a stable `code` (only the platform can lift it, so the apps
 * tell its staff to contact the platform); the other cases — no factory,
 * a deactivated employee — have none (FINAL_SYSTEM_CHECK.md C2).
 */
final class MembershipRefused extends HttpException
{
    public const FACTORY_SUSPENDED = 'factory_suspended';

    private function __construct(string $message, public readonly ?string $rule = null)
    {
        parent::__construct(403, $message);
    }

    public static function for(User $user): self
    {
        return new self('You do not have an active factory membership.', self::ofSuspendedFactory($user) ? self::FACTORY_SUSPENDED : null);
    }

    /** An owner, or an employee whose own access is active, of a suspended factory. */
    private static function ofSuspendedFactory(User $user): bool
    {
        return match ($user->role) {
            UserRole::FACTORY_OWNER => Factory::query()
                ->where('owner_id', $user->id)
                ->where('status', FactoryStatus::SUSPENDED)
                ->exists(),
            UserRole::EMPLOYEE => Employee::withoutGlobalScope('factory')
                ->where('user_id', $user->id)
                ->where('status', EmployeeStatus::ACTIVE)
                ->whereHas('factory', fn (Builder $q) => $q->where('status', FactoryStatus::SUSPENDED))
                ->exists(),
            default => false,
        };
    }
}
