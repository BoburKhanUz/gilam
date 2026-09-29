<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Subscriptions\ManageSubscriptionPlans;
use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\SubscriptionPlanRequest;
use App\Http\Resources\SubscriptionPlanResource;
use App\Http\Responses\ApiResponse;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Super Admin: the plan catalogue (SUBSCRIPTION_SAAS.md §10). Plans are never deleted. */
class SubscriptionPlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = SubscriptionPlan::query()->withCount('subscriptions')->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success([
            'plans' => SubscriptionPlanResource::collection($plans),
            // The feature catalogue (Phase 12): the plan form renders from it, never from plan codes.
            'features_catalogue' => array_map(fn (PlanFeature $f) => ['key' => $f->value, 'type' => $f->isLimit() ? 'limit' : 'flag'], PlanFeature::cases()),
        ]);
    }

    public function store(SubscriptionPlanRequest $request, ManageSubscriptionPlans $plans): JsonResponse
    {
        $plan = $plans->create($request->user(), $request->validated());

        return ApiResponse::success(['plan' => self::present($plan)], 'Plan created.', 201);
    }

    public function show(SubscriptionPlan $plan): JsonResponse
    {
        return ApiResponse::success(['plan' => self::present($plan)]);
    }

    public function update(SubscriptionPlanRequest $request, SubscriptionPlan $plan, ManageSubscriptionPlans $plans): JsonResponse
    {
        return ApiResponse::success(['plan' => self::present($plans->update($request->user(), $plan, $request->validated()))], 'Plan updated.');
    }

    public function activate(Request $request, SubscriptionPlan $plan, ManageSubscriptionPlans $plans): JsonResponse
    {
        return ApiResponse::success(['plan' => self::present($plans->setActive($request->user(), $plan, true))], 'Plan activated.');
    }

    public function deactivate(Request $request, SubscriptionPlan $plan, ManageSubscriptionPlans $plans): JsonResponse
    {
        return ApiResponse::success(['plan' => self::present($plans->setActive($request->user(), $plan, false))], 'Plan deactivated.');
    }

    private static function present(SubscriptionPlan $plan): SubscriptionPlanResource
    {
        return new SubscriptionPlanResource($plan->loadCount('subscriptions'));
    }
}
