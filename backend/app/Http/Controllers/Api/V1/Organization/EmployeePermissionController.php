<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Employees\SyncEmployeePermissions;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\SyncPermissionsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;

class EmployeePermissionController extends Controller
{
    /** The grantable catalog (owner-only permissions are never grantable). */
    public function catalog(): JsonResponse
    {
        $grantable = array_filter(Permission::cases(), fn (Permission $p) => ! $p->isOwnerOnly());

        return ApiResponse::success([
            'permissions' => array_values(array_map(fn (Permission $p) => [
                'key' => $p->value,
                'group' => $p->group(),
                'label' => $p->label(),
            ], $grantable)),
        ]);
    }

    public function show(Employee $employee): JsonResponse
    {
        return ApiResponse::success(['permissions' => self::keys($employee)]);
    }

    public function update(SyncPermissionsRequest $request, Employee $employee, SyncEmployeePermissions $action): JsonResponse
    {
        $diff = $action->handle($request->user(), $employee, $request->grants());

        return ApiResponse::success([
            'permissions' => self::keys($employee->load('permissions')),
            'granted' => $diff['granted'],
            'revoked' => $diff['revoked'],
        ], 'Permissions updated.');
    }

    /** @return list<string> */
    private static function keys(Employee $employee): array
    {
        return $employee->permissions->pluck('key')->sort()->values()->all();
    }
}
