<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Orders\OrderCalculator;
use App\Enums\OrderStatus;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Factory dashboard figures. Every metric has one exact definition —
 * docs/architecture/FACTORY_MANAGEMENT.md §6. Periods are whole dates in the
 * business timezone; timestamps are stored in UTC.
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
    public function build(int $factoryId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = (string) config('platform.business_timezone');
        $start = $from->setTimezone($timezone)->startOfDay()->utc();
        $end = $to->setTimezone($timezone)->addDay()->startOfDay()->utc(); // exclusive

        $orders = fn (): Builder => DB::table('orders')->where('factory_id', $factoryId);
        $completed = fn (): Builder => $orders()->where('status', OrderStatus::COMPLETED->value)
            ->where('completed_at', '>=', $start)->where('completed_at', '<', $end);
        $closed = fn (OrderStatus $status): int => $orders()->where('status', $status->value)
            ->where('cancelled_at', '>=', $start)->where('cancelled_at', '<', $end)->count();

        $byStatus = $orders()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $completedCount = $completed()->count();
        $billed = (int) $completed()->sum('final_total');
        $payments = fn (string $type): int => (int) DB::table('payments')->where('factory_id', $factoryId)
            ->where('status', 'completed')->where('type', $type)
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)->sum('amount');
        $cash = $payments('payment');
        $refunds = $payments('refund');
        $expenses = (int) DB::table('expenses')->where('factory_id', $factoryId)->whereNull('deleted_at')
            ->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])->sum('amount');
        $area = DB::table('order_items')
            ->joinSub($completed()->select('id'), 'done', 'done.id', '=', 'order_items.order_id')
            ->where('order_items.kind', 'main')->where('order_items.pricing_unit', 'sqm')
            ->sum('order_items.final_quantity');
        $open = fn (): Builder => $orders()->whereNotIn('status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value]);

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'timezone' => $timezone],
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
                'outstanding' => (int) $open()->where('remaining_amount', '>', 0)->sum('remaining_amount'),
                'orders_with_balance' => $open()->where('remaining_amount', '>', 0)->count(),
            ],
        ];
    }
}
