<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Employees\CreateEmployee;
use App\Domain\Employees\ManageEmployee;
use App\Enums\EmployeeStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListEmployeesRequest;
use App\Http\Requests\Api\V1\Organization\StoreEmployeeRequest;
use App\Http\Requests\Api\V1\Organization\UpdateEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Employees of the current factory (tenant scope: other factories' employees are 404). */
class EmployeeController extends Controller
{
    public function index(ListEmployeesRequest $request): JsonResponse
    {
        $pattern = $request->likePattern();

        $page = Employee::query()
            ->with(['user', 'permissions'])
            ->when($pattern, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('position', 'ilike', $pattern)
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'ilike', $pattern)
                    ->orWhere('phone', 'like', $pattern)
                    ->orWhere('email', 'ilike', $pattern))))
            ->when($request->validated('status'), fn (Builder $q, string $status) => match ($status) {
                'active' => $q->where('status', EmployeeStatus::ACTIVE)
                    ->whereHas('user', fn (Builder $u) => $u->where('status', UserStatus::ACTIVE)),
                'inactive' => $q->where('status', EmployeeStatus::INACTIVE),
                'suspended' => $q->whereHas('user', fn (Builder $u) => $u->where('status', UserStatus::SUSPENDED)),
            })
            ->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, EmployeeResource::class);
    }

    public function store(StoreEmployeeRequest $request, CreateEmployee $action): JsonResponse
    {
        $employee = $action->handle($request->user(), $request->account(), $request->profile(), $request->grants());

        return ApiResponse::success(['employee' => new EmployeeResource($employee->load(['user', 'permissions']))], 'Employee created.', 201);
    }

    public function show(Employee $employee): JsonResponse
    {
        return ApiResponse::success(['employee' => new EmployeeResource($employee->load(['user', 'permissions']))]);
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee, ManageEmployee $action): JsonResponse
    {
        $employee = $action->update($request->user(), $employee, $request->validated());

        return ApiResponse::success(['employee' => new EmployeeResource($employee->load(['user', 'permissions']))], 'Employee updated.');
    }

    public function destroy(Request $request, Employee $employee, ManageEmployee $action): JsonResponse
    {
        $action->delete($request->user(), $employee);

        return ApiResponse::success(message: 'Employee removed.');
    }
}
