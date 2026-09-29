<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Subscriptions\Entitlements;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Domain\Subscriptions\SubscriptionLifecycle;
use App\Domain\Subscriptions\SubscriptionOverview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\AssignSubscriptionRequest;
use App\Http\Requests\Api\V1\Admin\CancelSubscriptionRequest;
use App\Http\Requests\Api\V1\Admin\RecordSubscriptionPaymentRequest;
use App\Http\Resources\SubscriptionPaymentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Factory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Super Admin: one factory's subscription — assign / change plan, record a
 * manual payment (renewal), cancel (SUBSCRIPTION_SAAS.md §10, D11).
 */
class FactorySubscriptionController extends Controller
{
    public function show(Factory $factory): JsonResponse
    {
        return ApiResponse::success(self::overview($factory));
    }

    public function assign(AssignSubscriptionRequest $request, Factory $factory, SubscriptionLifecycle $lifecycle): JsonResponse
    {
        $lifecycle->assign($request->user(), $factory, $request->plan(), $request->payment());

        return ApiResponse::success(self::overview($factory), 'Subscription assigned.');
    }

    public function recordPayment(RecordSubscriptionPaymentRequest $request, Factory $factory, SubscriptionLifecycle $lifecycle): JsonResponse
    {
        $payment = $lifecycle->recordPayment($request->user(), $factory, $request->payment());

        return ApiResponse::success([
            'payment' => new SubscriptionPaymentResource($payment, forAdmin: true),
            ...self::overview($factory),
        ], 'Payment recorded.', 201);
    }

    public function cancel(CancelSubscriptionRequest $request, Factory $factory, SubscriptionLifecycle $lifecycle): JsonResponse
    {
        $lifecycle->cancel($request->user(), $factory, $request->immediately());

        return ApiResponse::success(self::overview($factory), 'Subscription cancelled.');
    }

    /** @return array<string, mixed> */
    private static function overview(Factory $factory): array
    {
        $entitlements = Entitlements::resolve(SubscriptionEntitlements::latest($factory->id), CarbonImmutable::now(), SubscriptionEntitlements::graceDays());

        return SubscriptionOverview::build($factory->id, $entitlements, forAdmin: true);
    }
}
