<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Services\ManageServiceCategories;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ServiceCategoryRequest;
use App\Http\Resources\ServiceCategoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Super Admin: the platform service catalogue (docs/api/v1/service-catalogue.md). Categories are never deleted. */
class ServiceCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = ServiceCategory::query()->withCount('services')->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success(['categories' => ServiceCategoryResource::collection($categories)]);
    }

    public function store(ServiceCategoryRequest $request, ManageServiceCategories $categories): JsonResponse
    {
        $category = $categories->create($request->user(), $request->validated());

        return ApiResponse::success(['category' => self::present($category)], 'Category created.', 201);
    }

    public function show(ServiceCategory $category): JsonResponse
    {
        return ApiResponse::success(['category' => self::present($category)]);
    }

    public function update(ServiceCategoryRequest $request, ServiceCategory $category, ManageServiceCategories $categories): JsonResponse
    {
        return ApiResponse::success(['category' => self::present($categories->update($request->user(), $category, $request->validated()))], 'Category updated.');
    }

    public function activate(Request $request, ServiceCategory $category, ManageServiceCategories $categories): JsonResponse
    {
        return ApiResponse::success(['category' => self::present($categories->setActive($request->user(), $category, true))], 'Category activated.');
    }

    public function deactivate(Request $request, ServiceCategory $category, ManageServiceCategories $categories): JsonResponse
    {
        return ApiResponse::success(['category' => self::present($categories->setActive($request->user(), $category, false))], 'Category deactivated.');
    }

    private static function present(ServiceCategory $category): ServiceCategoryResource
    {
        return new ServiceCategoryResource($category->loadCount('services'));
    }
}
