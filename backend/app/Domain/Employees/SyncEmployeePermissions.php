<?php

declare(strict_types=1);

namespace App\Domain\Employees;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Permission as PermissionRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Replaces an employee's grants with exactly the given set. Owner-only
 * permissions can never be granted. Takes effect on the employee's next
 * request (memberships are resolved per request).
 */
final class SyncEmployeePermissions
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<Permission>  $permissions
     * @return array{granted: list<string>, revoked: list<string>}
     */
    public function handle(User $owner, Employee $employee, array $permissions): array
    {
        $ownerOnly = array_values(array_filter($permissions, fn (Permission $p) => $p->isOwnerOnly()));

        if ($ownerOnly !== []) {
            throw new DomainRuleViolation('These permissions belong to the factory owner and cannot be granted: '
                .implode(', ', array_map(fn (Permission $p) => $p->value, $ownerOnly)).'.');
        }

        return DB::transaction(function () use ($owner, $employee, $permissions) {
            $wanted = array_values(array_unique(array_map(fn (Permission $p) => $p->value, $permissions)));
            $ids = PermissionRecord::whereIn('key', $wanted)->pluck('id', 'key');

            if ($ids->count() !== count($wanted)) {
                throw new DomainRuleViolation('The permission catalog is not seeded; run the PermissionSeeder.');
            }

            $current = $employee->permissions()->pluck('key')->all();
            $employee->permissions()->sync($ids->mapWithKeys(fn (int $id) => [$id => ['granted_by' => $owner->id]])->all());

            $diff = [
                'granted' => array_values(array_diff($wanted, $current)),
                'revoked' => array_values(array_diff($current, $wanted)),
            ];

            if ($diff['granted'] !== [] || $diff['revoked'] !== []) {
                $this->audit->record($owner, AuditAction::EMPLOYEE_PERMISSIONS_CHANGED, $employee, $diff);
            }

            $employee->unsetRelation('permissions');

            return $diff;
        });
    }
}
