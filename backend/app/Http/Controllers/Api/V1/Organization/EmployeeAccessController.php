<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Employees\ManageEmployee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ResetPasswordRequest;
use App\Http\Resources\EmployeeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Employee lifecycle (docs/architecture/FACTORY_MANAGEMENT.md §4). Owner only. */
class EmployeeAccessController extends Controller
{
    public function __construct(private readonly ManageEmployee $employees) {}

    public function activate(Request $request, Employee $employee): JsonResponse
    {
        return $this->respond($this->employees->activate($request->user(), $employee), 'Employee activated.');
    }

    public function deactivate(Request $request, Employee $employee): JsonResponse
    {
        return $this->respond($this->employees->deactivate($request->user(), $employee), 'Employee deactivated.');
    }

    public function suspend(Request $request, Employee $employee): JsonResponse
    {
        return $this->respond($this->employees->suspend($request->user(), $employee), 'Employee suspended.');
    }

    public function revokeAccess(Request $request, Employee $employee): JsonResponse
    {
        $revoked = $this->employees->revokeAccess($request->user(), $employee);

        return ApiResponse::success(['revoked_sessions' => $revoked], 'All sessions of the employee were ended.');
    }

    public function resetPassword(ResetPasswordRequest $request, Employee $employee): JsonResponse
    {
        $this->employees->resetPassword($request->user(), $employee, (string) $request->validated('password'));

        return ApiResponse::success(message: 'Password reset. All sessions of the employee were ended.');
    }

    private function respond(Employee $employee, string $message): JsonResponse
    {
        return ApiResponse::success(['employee' => new EmployeeResource($employee->load(['user', 'permissions']))], $message);
    }
}
