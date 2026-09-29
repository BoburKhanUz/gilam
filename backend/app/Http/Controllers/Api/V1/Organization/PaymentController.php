<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Reports\PaymentJournal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListPaymentsRequest;
use App\Http\Resources\PaymentJournalResource;
use App\Http\Responses\ApiResponse;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The factory's payments journal (Phase 9, G6): payments and refunds of its
 * own orders, newest first. `totals` sums the completed rows of the same
 * filter (same definition as the dashboard's cash figures); `period` echoes
 * the resolved period (null: all time).
 */
class PaymentController extends Controller
{
    public function index(ListPaymentsRequest $request, TenantContext $context): JsonResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $filtered = fn (): Builder => PaymentJournal::query($context->factoryId(), $period, $request->validated('method'), $request->validated('type'));

        $page = PaymentJournal::ordered($filtered()->with('order.factoryCustomer'))->paginate($request->perPage());

        $response = ApiResponse::paginated($page, PaymentJournalResource::class);
        $body = $response->getData(true);
        $body['data']['totals'] = PaymentJournal::totals($filtered());
        $body['data']['period'] = $period?->toArray();

        return $response->setData($body);
    }
}
