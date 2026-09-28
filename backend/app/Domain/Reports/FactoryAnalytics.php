<?php

declare(strict_types=1);

namespace App\Domain\Reports;

use App\Domain\Orders\OrderCalculator;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Factory analytics (`analytics.view`): trend, services, customers. Every
 * figure is one SQL aggregate over the factory's own rows; definitions in
 * docs/architecture/FINANCE_ANALYTICS.md §9. Money: whole soʻm.
 */
final class FactoryAnalytics
{
    public const BUCKETS = ['day', 'week', 'month'];

    /** An explicitly requested bucket may produce at most this many buckets. */
    public const MAX_BUCKETS = 62;

    public static function defaultBucket(ReportPeriod $period): string
    {
        return match (true) {
            $period->days() <= 31 => 'day',
            $period->days() <= 92 => 'week',
            default => 'month',
        };
    }

    /**
     * Consecutive buckets covering the period exactly, clipped to its ends
     * (weeks run Monday … Sunday).
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function buckets(ReportPeriod $period, string $bucket): array
    {
        $buckets = [];

        for ($cursor = $period->from; $cursor->lessThanOrEqualTo($period->to);) {
            $end = match ($bucket) {
                'day' => $cursor,
                'week' => $cursor->startOfWeek(CarbonInterface::MONDAY)->addDays(6),
                'month' => $cursor->endOfMonth()->startOfDay(),
            };
            $end = $end->greaterThan($period->to) ? $period->to : $end;
            $buckets[] = [$cursor, $end];
            $cursor = $end->addDay();
        }

        return $buckets;
    }

    /** @return array<string, mixed> */
    public function trend(int $factoryId, ReportPeriod $period, string $bucket): array
    {
        $buckets = self::buckets($period, $bucket);
        $index = [];
        foreach ($buckets as $i => [$from, $to]) {
            for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
                $index[$day->format('Y-m-d')] = $i;
            }
        }

        $empty = ['gross_revenue' => 0, 'refunds' => 0, 'expenses' => 0, 'orders_completed' => 0, 'billed_order_value' => 0];
        $values = array_fill(0, count($buckets), $empty);
        $add = function (string $day, string $field, int $value) use (&$values, $index) {
            $values[$index[$day]][$field] += $value;
        };

        foreach ($this->localDays(DB::table('payments'), 'paid_at', $factoryId, $period)
            ->where('status', PaymentStatus::COMPLETED->value)
            ->addSelect('type', DB::raw('SUM(amount) AS total'))->groupBy('local_day', 'type')->get() as $row) {
            $add($row->local_day, $row->type === PaymentType::REFUND->value ? 'refunds' : 'gross_revenue', (int) $row->total);
        }

        foreach (DB::table('expenses')->where('factory_id', $factoryId)->whereNull('deleted_at')
            ->where('spent_on', '>=', $period->fromDate())->where('spent_on', '<=', $period->toDate())
            ->selectRaw("to_char(spent_on, 'YYYY-MM-DD') AS local_day, SUM(amount) AS total")->groupBy('local_day')->get() as $row) {
            $add($row->local_day, 'expenses', (int) $row->total);
        }

        foreach ($this->localDays(DB::table('orders'), 'completed_at', $factoryId, $period)
            ->where('status', OrderStatus::COMPLETED->value)
            ->addSelect(DB::raw('COUNT(*) AS n'), DB::raw('COALESCE(SUM(final_total), 0) AS billed'))->groupBy('local_day')->get() as $row) {
            $add($row->local_day, 'orders_completed', (int) $row->n);
            $add($row->local_day, 'billed_order_value', (int) $row->billed);
        }

        $series = [];
        foreach ($buckets as $i => [$from, $to]) {
            $series[] = ['bucket_start' => $from->format('Y-m-d'), 'bucket_end' => $to->format('Y-m-d'), ...self::derived($values[$i])];
        }

        $totals = $empty;
        foreach ($values as $v) {
            foreach ($v as $field => $amount) {
                $totals[$field] += $amount;
            }
        }

        return ['period' => $period->toArray(), 'bucket' => $bucket, 'series' => $series, 'totals' => self::derived($totals)];
    }

    /** @return array<string, mixed> */
    public function services(int $factoryId, ReportPeriod $period): array
    {
        $rows = DB::table('order_items')
            ->joinSub($this->completed($factoryId, $period)->select('id'), 'done', 'done.id', '=', 'order_items.order_id')
            ->join('services', 'services.id', '=', 'order_items.service_id')
            ->where('order_items.factory_id', $factoryId)
            ->groupBy('order_items.service_id', 'services.name', 'order_items.pricing_unit')
            ->select('order_items.service_id', 'services.name', 'order_items.pricing_unit')
            ->selectRaw('COUNT(DISTINCT order_items.order_id) AS orders, COUNT(*) AS items')
            ->selectRaw('COALESCE(SUM(COALESCE(order_items.final_quantity, order_items.estimated_quantity)), 0) AS quantity')
            ->selectRaw('COALESCE(SUM(COALESCE(order_items.final_amount, order_items.estimated_amount)), 0) AS amount')
            ->get();

        $itemsAmount = (int) $rows->sum(fn ($row) => (int) $row->amount);
        $billed = (int) $this->completed($factoryId, $period)->sum('final_total');
        $scale = OrderCalculator::QUANTITY_SCALE;

        $items = $rows->map(fn ($row) => [
            'service_id' => (int) $row->service_id,
            'service_name' => $row->name,
            'pricing_unit' => $row->pricing_unit,
            'orders' => (int) $row->orders,
            'items' => (int) $row->items,
            'quantity' => Decimal::fromScaledInt(Decimal::toScaledInt((string) $row->quantity, $scale), $scale),
            'amount' => (int) $row->amount,
            'share_bp' => $itemsAmount === 0 ? 0 : Decimal::divideRoundHalfUp((int) $row->amount * 10_000, $itemsAmount),
        ])->sortBy([['amount', 'desc'], ['service_id', 'asc'], ['pricing_unit', 'asc']])->values()->all();

        return [
            'period' => $period->toArray(),
            'items' => $items,
            'totals' => [
                'items_amount' => $itemsAmount,
                'billed_order_value' => $billed,
                // Order-level: minimum-order top-up − discount (delivery is an item).
                'order_adjustments' => $billed - $itemsAmount,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function customers(int $factoryId, ReportPeriod $period, bool $withTopCustomers): array
    {
        $orders = fn (): Builder => DB::table('orders')->where('factory_id', $factoryId);
        $start = $period->startUtc();
        $end = $period->endUtcExclusive();

        $active = (int) $orders()->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->distinct()->count('factory_customer_id');
        $new = DB::query()->fromSub($orders()->select('factory_customer_id')->selectRaw('MIN(created_at) AS first_at')->groupBy('factory_customer_id'), 'firsts')
            ->where('first_at', '>=', $start)->where('first_at', '<', $end)->count();
        $withBalance = (int) $orders()->whereNotIn('status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value])
            ->where('remaining_amount', '>', 0)->distinct()->count('factory_customer_id');

        $top = null;
        if ($withTopCustomers) {
            $top = $this->completed($factoryId, $period)
                ->join('factory_customers', 'factory_customers.id', '=', 'orders.factory_customer_id')
                ->groupBy('orders.factory_customer_id', 'factory_customers.name', 'factory_customers.phone')
                ->select('orders.factory_customer_id', 'factory_customers.name', 'factory_customers.phone')
                ->selectRaw('COUNT(*) AS orders, SUM(orders.final_total) AS billed')
                ->orderByDesc('billed')->orderBy('orders.factory_customer_id')->limit(10)->get()
                ->map(fn ($row) => [
                    'factory_customer_id' => (int) $row->factory_customer_id,
                    'name' => $row->name,
                    'phone' => $row->phone,
                    'orders' => (int) $row->orders,
                    'billed' => (int) $row->billed,
                ])->all();
        }

        return [
            'period' => $period->toArray(),
            'active' => $active,
            'new' => $new,
            'returning' => $active - $new,
            'with_balance' => $withBalance,
            'top_by_billed' => $top,
        ];
    }

    /** Orders completed in the period. */
    private function completed(int $factoryId, ReportPeriod $period): Builder
    {
        return DB::table('orders')->where('orders.factory_id', $factoryId)->where('orders.status', OrderStatus::COMPLETED->value)
            ->where('orders.completed_at', '>=', $period->startUtc())->where('orders.completed_at', '<', $period->endUtcExclusive());
    }

    /** Rows of the factory in the period, with the business date of $column as `local_day`. */
    private function localDays(Builder $query, string $column, int $factoryId, ReportPeriod $period): Builder
    {
        return $query->where('factory_id', $factoryId)
            ->where($column, '>=', $period->startUtc())->where($column, '<', $period->endUtcExclusive())
            ->selectRaw("to_char(({$column} AT TIME ZONE 'UTC') AT TIME ZONE ?, 'YYYY-MM-DD') AS local_day", [ReportPeriod::timezone()]);
    }

    /**
     * @param  array<string, int>  $v
     * @return array<string, int>
     */
    private static function derived(array $v): array
    {
        return [
            'gross_revenue' => $v['gross_revenue'],
            'refunds' => $v['refunds'],
            'net_revenue' => $v['gross_revenue'] - $v['refunds'],
            'expenses' => $v['expenses'],
            'operating_result' => $v['gross_revenue'] - $v['refunds'] - $v['expenses'],
            'orders_completed' => $v['orders_completed'],
            'billed_order_value' => $v['billed_order_value'],
        ];
    }
}
