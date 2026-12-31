<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicRegionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Region;
use Illuminate\Http\JsonResponse;

/** No login needed: every region and district, and whether the service is open there. */
class RegionController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'regions' => PublicRegionResource::collection(Region::query()->with('districts')->orderBy('sort_order')->get()),
        ]);
    }
}
