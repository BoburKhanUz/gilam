<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Orders\OrderCalculator;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Factory dashboard figures. Every metric has one exact definition —
 * docs/architecture/FACTORY_MANAGEMENT.md §6 and FINANCE_ANALYTICS.md §9.
 * Periods are whole dates in the business timezone; timestamps are stored
 * in UTC. Receivables and credits are point-in-time figures.
 */
final class FactoryDashboard
{
    private const PIPELINE = [
        'new' => [OrderStatus::PENDING],
        'accepted' => [OrderStatus::ACCEPTED, OrderStatus::PICKUP],
        'awaiting_measurement' => [OrderStatus::RECEIVED, OrderStatus::MEASURING],
        'in_process' => [OrderStatus::WASHING, OrderStatus::DRYING],
        'ready' => [OrderStatus::READY],
        'delivering' => [OrderStatus::DELIVERING],
    ];

    /** @return array<string, mixed> */
    public function build(int $factoryId, ReportPeriod $period): array
    {
        $start = $period->startUtc();
        $end = $period->endUtcExclusive();

        $orders = fn (): Builder => DB::table('orders')->where('factory_id', $factoryId);
        $completed = fn (): Builder => $orders()->where('status', OrderStatus::COMPLETED->value)
            ->where('completed_at', '>=', $start)->where('completed_at', '<', $end);
        $closed = fn (OrderStatus $status): int => $orders()->where('status', $status->value)
            ->where('cancelled_at', '>=', $start)->where('cancelled_at', '<', $end)->count();

        $byStatus = $orders()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $done = $completed()->selectRaw('count(*) AS n, COALESCE(SUM(final_total), 0) AS billed')->first();
        $completedCount = (int) $done->n;
        $billed = (int) $done->billed;

        // Completed payments / refunds in the period, per method (one query).
        $money = DB::table('payments')->where('factory_id', $factoryId)
            ->where('status', PaymentStatus::COMPLETED->value)
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
            ->select('method', 'type', DB::raw('SUM(amount) AS total'))->groupBy('method', 'type')->get();
        $sum = fn (PaymentType $type, ?PaymentMethod $method = null): int => (int) $money
            ->where('type', $type->value)
            ->when($method !== null, fn ($rows) => $rows->where('method', $method->value))
            ->sum('total');
        $cash = $sum(PaymentType::PAYMENT);
        $refunds = $sum(PaymentType::REFUND);

        // Non-deleted expenses in the period, per category (one query).
        $expenseRows = DB::table('expenses')->where('factory_id', $factoryId)->whereNull('deleted_at')
            ->where('spent_on', '>=', $period->fromDate())->where('spent_on', '<=', $period->toDate())
            ->select('category', DB::raw('SUM(amount) AS amount'), DB::raw('COUNT(*) AS n'))->groupBy('category')->get();
        $expenses = (int) $expenseRows->sum('amount');

        $area = DB::table('order_items')
            ->joinSub($completed()->select('id'), 'done', 'done.id', '=', 'order_items.order_id')
            ->where('order_items.kind', 'main')->where('order_items.pricing_unit', 'sqm')
            ->sum('order_items.final_quantity');
        $receivables = $orders()->whereNotIn('status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value])
            ->where('remaining_amount', '>', 0)
            ->selectRaw('COALESCE(SUM(remaining_amount), 0) AS total, COUNT(*) AS n')->first();
        $credits = $orders()->where('credit_amount', '>', 0)
            ->selectRaw('COALESCE(SUM(credit_amount), 0) AS total, COUNT(*) AS n')->first();

        return [
            'period' => $period->toArray(),
            'pipeline' => array_map(
                fn (array $statuses) => (int) collect($statuses)->sum(fn (OrderStatus $s) => $byStatus[$s->value] ?? 0),
                self::PIPELINE,
            ),
            'orders' => [
                'created' => $orders()->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
                'completed' => $completedCount,
                'cancelled' => $closed(OrderStatus::CANCELLED),
                'rejected' => $closed(OrderStatus::REJECTED),
            ],
            'billed_order_value' => $billed,
            'average_order_value' => $completedCount === 0 ? null : Decimal::divideRoundHalfUp($billed, $completedCount),
            'area_washed_sqm' => Decimal::fromScaledInt(Decimal::toScaledInt((string) ($area ?? '0'), OrderCalculator::QUANTITY_SCALE), OrderCalculator::QUANTITY_SCALE),
            'cash_collected' => $cash,
            'refunds' => $refunds,
            'net_cash' => $cash - $refunds,
            'expenses' => $expenses,
            'operating_result' => $cash - $refunds - $expenses,
            'receivables' => [
                'outstanding' => (int) $receivables->total,
                'orders_with_balance' => (int) $receivables->n,
            ],
            'credits' => [
                'outstanding' => (int) $credits->total,
                'orders_with_credit' => (int) $credits->n,
            ],
            'by_method' => array_map(fn (PaymentMethod $method) => [
                'method' => $method->value,
                'collected' => $sum(PaymentType::PAYMENT, $method),
                'refunds' => $sum(PaymentType::REFUND, $method),
                'net' => $sum(PaymentType::PAYMENT, $method) - $sum(PaymentType::REFUND, $method),
            ], PaymentMethod::cases()),
            'expenses_by_category' => $expenseRows
                ->map(fn ($row) => ['category' => $row->category, 'amount' => (int) $row->amount, 'count' => (int) $row->n])
                ->filter(fn (array $row) => $row['amount'] > 0)
                ->sortBy([['amount', 'desc'], ['category', 'asc']])
                ->values()->all(),
        ];
    }
}
