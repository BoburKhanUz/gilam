<?php

declare(strict_types=1);

namespace App\Domain\Employees;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Staff\StaffAccounts;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Owner-only employee lifecycle (docs/architecture/FACTORY_MANAGEMENT.md §4):
 *   deactivate  -> no factory access, login still possible
 *   activate    -> factory access and login restored
 *   suspend     -> login blocked, every session ended
 *   revoke      -> every session ended
 *   delete      -> employment ended (soft delete), login blocked
 */
final class ManageEmployee
{
    public function __construct(private readonly StaffAccounts $accounts, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function update(User $owner, Employee $employee, array $data): Employee
    {
        return DB::transaction(function () use ($owner, $employee, $data) {
            $changes = $this->accounts->updateIdentity($employee->user, $data);

            $employee->fill(array_intersect_key($data, array_flip(['position', 'hired_on'])));
            $changes += AuditLogger::changes($employee);
            $employee->forceFill(['updated_by' => $owner->id])->save();

            if ($changes !== []) {
                $this->audit->record($owner, AuditAction::EMPLOYEE_UPDATED, $employee, ['changes' => $changes]);
            }

            return $employee;
        });
    }

    public function activate(User $owner, Employee $employee): Employee
    {
        return DB::transaction(function () use ($owner, $employee) {
            $employee->forceFill(['status' => EmployeeStatus::ACTIVE, 'updated_by' => $owner->id])->save();
            $this->accounts->reactivate($employee->user);
            $this->audit->record($owner, AuditAction::EMPLOYEE_ACTIVATED, $employee);

            return $employee;
        });
    }

    public function deactivate(User $owner, Employee $employee): Employee
    {
        return DB::transaction(function () use ($owner, $employee) {
            $employee->forceFill(['status' => EmployeeStatus::INACTIVE, 'updated_by' => $owner->id])->save();
            $this->audit->record($owner, AuditAction::EMPLOYEE_DEACTIVATED, $employee);

            return $employee;
        });
    }

    public function suspend(User $owner, Employee $employee): Employee
    {
        return DB::transaction(function () use ($owner, $employee) {
            $this->accounts->suspend($employee->user);
            $this->audit->record($owner, AuditAction::EMPLOYEE_SUSPENDED, $employee);

            return $employee;
        });
    }

    public function revokeAccess(User $owner, Employee $employee): int
    {
        return DB::transaction(function () use ($owner, $employee) {
            $revoked = $this->accounts->revokeTokens($employee->user);
            $this->audit->record($owner, AuditAction::EMPLOYEE_ACCESS_REVOKED, $employee, ['revoked_tokens' => $revoked]);

            return $revoked;
        });
    }

    public function resetPassword(User $owner, Employee $employee, string $password): void
    {
        DB::transaction(function () use ($owner, $employee, $password) {
            $this->accounts->resetPassword($employee->user, $password);
            $this->audit->record($owner, AuditAction::EMPLOYEE_PASSWORD_RESET, $employee);
        });
    }

    public function delete(User $owner, Employee $employee): void
    {
        DB::transaction(function () use ($owner, $employee) {
            $this->accounts->suspend($employee->user);
            $employee->forceFill(['deleted_by' => $owner->id])->save();
            $employee->delete();
            $this->audit->record($owner, AuditAction::EMPLOYEE_DELETED, $employee);
        });
    }
}
