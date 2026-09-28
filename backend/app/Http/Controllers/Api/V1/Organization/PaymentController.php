<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Reports\ReportPeriod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListPaymentsRequest;
use App\Http\Resources\PaymentJournalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Payment;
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
    public function index(ListPaymentsRequest $request): JsonResponse
    {
        $period = $request->reportPeriod(defaultToday: false);
        $filtered = fn (): Builder => Payment::query()
            ->when($period, fn (Builder $q, ReportPeriod $p) => $q->where('paid_at', '>=', $p->startUtc())->where('paid_at', '<', $p->endUtcExclusive()))
            ->when($request->validated('method'), fn (Builder $q, string $m) => $q->where('method', $m))
            ->when($request->validated('type'), fn (Builder $q, string $t) => $q->where('type', $t));

        $page = $filtered()
            ->with('order.factoryCustomer')
            ->orderByRaw('paid_at desc nulls last')->orderByDesc('id')
            ->paginate($request->perPage());

        $sums = $filtered()->where('status', PaymentStatus::COMPLETED->value)->toBase()
            ->selectRaw('type, sum(amount) as total, count(*) as n')->groupBy('type')->get()->keyBy('type');
        $sum = fn (PaymentType $t): int => (int) ($sums[$t->value]->total ?? 0);

        $response = ApiResponse::paginated($page, PaymentJournalResource::class);
        $body = $response->getData(true);
        $body['data']['totals'] = [
            'payments' => $sum(PaymentType::PAYMENT),
            'refunds' => $sum(PaymentType::REFUND),
            'net' => $sum(PaymentType::PAYMENT) - $sum(PaymentType::REFUND),
            'count' => (int) $sums->sum('n'),
        ];
        $body['data']['period'] = $period?->toArray();

        return $response->setData($body);
    }
}
