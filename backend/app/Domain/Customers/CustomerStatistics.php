<?php

declare(strict_types=1);

namespace App\Domain\Customers;

use App\Enums\OrderStatus;
use App\Models\FactoryCustomer;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One factory customer's figures, derived from orders only (payments and
 * refunds reach them through orders.paid_amount). Definitions:
 * docs/architecture/CUSTOMER_MANAGEMENT.md §8. No orders → zeros and nulls.
 */
final class CustomerStatistics
{
    /** @return array<string, mixed> */
    public function for(FactoryCustomer $customer): array
    {
        $excluded = [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value];
        $orders = DB::table('orders')->where('factory_customer_id', $customer->id)->where('factory_id', $customer->factory_id);

        $byStatus = (clone $orders)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $counted = (clone $orders)->whereNotIn('status', $excluded)->selectRaw(
            'COALESCE(SUM(COALESCE(final_total, estimated_total)), 0) AS billed,
             COALESCE(SUM(paid_amount), 0) AS paid,
             COALESCE(SUM(GREATEST(remaining_amount, 0)), 0) AS outstanding'
        )->first();
        $completed = (clone $orders)->where('status', OrderStatus::COMPLETED->value)
            ->selectRaw('count(*) AS n, COALESCE(SUM(final_total), 0) AS value')->first();
        $dates = (clone $orders)->selectRaw('MIN(created_at) AS first, MAX(created_at) AS last')->first();

        $count = fn (OrderStatus $s): int => (int) ($byStatus[$s->value] ?? 0);
        $completedCount = (int) $completed->n;

        return [
            'orders' => [
                'total' => (int) $byStatus->sum(),
                'open' => (int) collect(OrderStatus::cases())
                    ->reject(fn (OrderStatus $s) => in_array($s, [OrderStatus::COMPLETED, OrderStatus::CANCELLED, OrderStatus::REJECTED], true))
                    ->sum($count),
                'completed' => $completedCount,
                'cancelled' => $count(OrderStatus::CANCELLED),
                'rejected' => $count(OrderStatus::REJECTED),
                'by_status' => collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => $count($s)])->all(),
            ],
            'total_billed' => (int) $counted->billed,
            'total_paid' => (int) $counted->paid,
            'outstanding' => (int) $counted->outstanding,
            'average_completed_order_value' => $completedCount === 0 ? null : Decimal::divideRoundHalfUp((int) $completed->value, $completedCount),
            'first_order_at' => self::iso($dates->first),
            'last_order_at' => self::iso($dates->last),
        ];
    }

    private static function iso(?string $timestamp): ?string
    {
        return $timestamp === null ? null : CarbonImmutable::parse($timestamp, 'UTC')->toIso8601String();
    }
}
