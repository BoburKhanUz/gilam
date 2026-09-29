<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

/**
 * The factory's payments journal (Phase 9 G6 / Phase 10): one filter shared
 * by the paginated list and the CSV export, so both return the same rows
 * and totals. Scoped to the given factory explicitly (a streamed export
 * runs after the request pipeline).
 */
final class PaymentJournal
{
    /** @return Builder<Payment> */
    public static function query(int $factoryId, ?ReportPeriod $period, ?string $method = null, ?string $type = null): Builder
    {
        return Payment::query()->withoutGlobalScope('factory')->where('payments.factory_id', $factoryId)
            ->when($period, fn (Builder $q, ReportPeriod $p) => $q->where('paid_at', '>=', $p->startUtc())->where('paid_at', '<', $p->endUtcExclusive()))
            ->when($method, fn (Builder $q, string $m) => $q->where('method', $m))
            ->when($type, fn (Builder $q, string $t) => $q->where('type', $t));
    }

    /** Newest first. @param Builder<Payment> $query @return Builder<Payment> */
    public static function ordered(Builder $query): Builder
    {
        return $query->orderByRaw('paid_at desc nulls last')->orderByDesc('id');
    }

    /**
     * Completed rows of the filter (the dashboard's cash definition).
     *
     * @param  Builder<Payment>  $query
     * @return array{payments: int, refunds: int, net: int, count: int}
     */
    public static function totals(Builder $query): array
    {
        $sums = $query->where('status', PaymentStatus::COMPLETED->value)->toBase()
            ->selectRaw('type, sum(amount) as total, count(*) as n')->groupBy('type')->get()->keyBy('type');
        $sum = fn (PaymentType $t): int => (int) ($sums[$t->value]->total ?? 0);

        return [
            'payments' => $sum(PaymentType::PAYMENT),
            'refunds' => $sum(PaymentType::REFUND),
            'net' => $sum(PaymentType::PAYMENT) - $sum(PaymentType::REFUND),
            'count' => (int) $sums->sum('n'),
        ];
    }
}
