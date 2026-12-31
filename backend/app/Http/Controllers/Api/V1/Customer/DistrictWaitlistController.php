<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\ServiceAreas\DistrictWaitlist;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\District;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The districts whose opening the signed-in customer waits for. */
class DistrictWaitlistController extends Controller
{
    public function __construct(private readonly DistrictWaitlist $waitlist) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(['district_ids' => $this->waitlist->of($request->user())]);
    }

    public function store(Request $request, District $district): JsonResponse
    {
        $this->waitlist->join($request->user(), $district);

        return ApiResponse::success(['district_ids' => $this->waitlist->of($request->user())], 'We will tell you when the district opens.', 201);
    }

    public function destroy(Request $request, District $district): JsonResponse
    {
        $this->waitlist->leave($request->user(), $district->id);

        return ApiResponse::success(['district_ids' => $this->waitlist->of($request->user())], 'Removed from the waiting list.');
    }
}
