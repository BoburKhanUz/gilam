<?php

declare(strict_types=1);

namespace App\Domain\Factories;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\FactoryStatus;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin only. Suspension blocks the owner's and employees' operational
 * access (the membership resolver ignores suspended factories) and hides the
 * factory from the public directory. Nothing is deleted.
 */
final class ChangeFactoryStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $admin, Factory $factory, FactoryStatus $status, string $reason): Factory
    {
        if ($factory->status === $status) {
            throw new DomainRuleViolation("The factory is already {$status->value}.");
        }

        return DB::transaction(function () use ($admin, $factory, $status, $reason) {
            $from = $factory->status;
            $factory->forceFill(['status' => $status])->save();

            $this->audit->record(
                $admin,
                $status === FactoryStatus::SUSPENDED ? AuditAction::FACTORY_SUSPENDED : AuditAction::FACTORY_ACTIVATED,
                $factory,
                ['from' => $from->value, 'to' => $status->value, 'reason' => $reason],
                factoryId: $factory->id,
            );

            return $factory;
        });
    }
}
