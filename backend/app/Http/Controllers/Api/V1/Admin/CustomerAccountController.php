<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Platform\CustomerSupport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\LookupCustomerRequest;
use App\Http\Requests\Api\V1\Organization\ResetPasswordRequest;
use App\Http\Resources\AdminCustomerResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Super Admin: customer account support (Phase 16b; docs/api/v1/admin-customers.md). */
class CustomerAccountController extends Controller
{
    public function __construct(private readonly CustomerSupport $support) {}

    public function lookup(LookupCustomerRequest $request): JsonResponse
    {
        $customer = $this->support->lookup($request->string('login')->toString());

        return ApiResponse::success(['customer' => new AdminCustomerResource($customer)]);
    }

    public function resetPassword(ResetPasswordRequest $request, User $customer): JsonResponse
    {
        $this->support->resetPassword($request->user(), $customer, (string) $request->validated('password'));

        return ApiResponse::success(message: 'Password reset. All sessions of the customer were ended.');
    }
}
