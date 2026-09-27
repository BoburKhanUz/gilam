<?php

declare(strict_types=1);

namespace App\Domain\Employees;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Staff\StaffAccounts;
use App\Enums\EmployeeStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Owner only (Decision 1). The employee always joins the owner's factory from
 * the resolved tenant context — never a client-supplied factory. Permissions:
 * none unless the owner lists them (Decision 2).
 */
final class CreateEmployee
{
    public function __construct(
        private readonly StaffAccounts $accounts,
        private readonly SyncEmployeePermissions $permissions,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array<string, mixed>  $account  first_name, last_name, phone, email, password
     * @param  array<string, mixed>  $profile  position, hired_on, status
     * @param  list<Permission>  $grants
     */
    public function handle(User $owner, array $account, array $profile, array $grants = []): Employee
    {
        return DB::transaction(function () use ($owner, $account, $profile, $grants) {
            $user = $this->accounts->create(UserRole::EMPLOYEE, $account);

            $employee = new Employee(array_intersect_key($profile, array_flip(['position', 'hired_on'])));
            $employee->forceFill([
                'factory_id' => $this->context->factoryId(),
                'user_id' => $user->id,
                'status' => $profile['status'] ?? EmployeeStatus::ACTIVE,
                'created_by' => $owner->id,
            ])->save();

            $this->audit->record($owner, AuditAction::EMPLOYEE_CREATED, $employee, [
                'user_id' => $user->id,
                'phone' => $user->phone,
                'position' => $employee->position,
            ]);

            if ($grants !== []) {
                $this->permissions->handle($owner, $employee, $grants);
            }

            return $employee;
        });
    }
}
