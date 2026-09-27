<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Super Admin management of factory-owner accounts. */
final class UpdateFactoryOwner
{
    public function __construct(private readonly StaffAccounts $accounts, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function identity(User $admin, User $owner, array $data): User
    {
        $this->assertOwner($owner);

        return DB::transaction(function () use ($admin, $owner, $data) {
            $changes = $this->accounts->updateIdentity($owner, $data);

            if ($changes !== []) {
                $this->audit->record($admin, AuditAction::OWNER_UPDATED, $owner, ['changes' => $changes], $this->factoryId($owner));
            }

            return $owner;
        });
    }

    public function suspend(User $admin, User $owner, string $reason): void
    {
        $this->assertOwner($owner);
        DB::transaction(function () use ($admin, $owner, $reason) {
            $this->accounts->suspend($owner);
            $this->audit->record($admin, AuditAction::OWNER_SUSPENDED, $owner, ['reason' => $reason], $this->factoryId($owner));
        });
    }

    public function activate(User $admin, User $owner): void
    {
        $this->assertOwner($owner);
        DB::transaction(function () use ($admin, $owner) {
            $this->accounts->reactivate($owner);
            $this->audit->record($admin, AuditAction::OWNER_ACTIVATED, $owner, factoryId: $this->factoryId($owner));
        });
    }

    public function resetPassword(User $admin, User $owner, string $password): void
    {
        $this->assertOwner($owner);
        DB::transaction(function () use ($admin, $owner, $password) {
            $this->accounts->resetPassword($owner, $password);
            $this->audit->record($admin, AuditAction::OWNER_PASSWORD_RESET, $owner, factoryId: $this->factoryId($owner));
        });
    }

    private function assertOwner(User $user): void
    {
        if ($user->role !== UserRole::FACTORY_OWNER) {
            throw new DomainRuleViolation('This account is not a factory owner.');
        }
    }

    private function factoryId(User $owner): ?int
    {
        return $owner->ownedFactory?->id;
    }
}
