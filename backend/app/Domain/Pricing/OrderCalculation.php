<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\DomainRuleViolation;
use App\Enums\OrderPaymentState;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * An order's calculations, rebuilt from its own snapshots (never current
 * prices): the estimate, the final calculation (stored, or a preview with
 * measurements not yet recorded), their difference and the payment position.
 */
final class OrderCalculation
{
    public function __construct(private readonly PricingEngine $engine) {}

    public function estimate(Order $order): CalculationResult
    {
        return $this->run($order, $this->items($order)->map(fn (OrderItem $item) => PricingLine::forOrderItem($item, 'estimate'))->all());
    }

    /** The stored final calculation, or null before final pricing. */
    public function final(Order $order): ?CalculationResult
    {
        if (! $order->isFinallyPriced()) {
            return null;
        }

        return $this->run($order, $this->items($order)->map(fn (OrderItem $item) => PricingLine::forOrderItem($item, 'final'))->all());
    }

    /**
     * What the final calculation would be with these measurements (keyed by
     * order item id); other items use their recorded measurement, else the
     * estimate. Nothing is stored.
     *
     * @param  array<int, array{length?: ?string, width?: ?string, quantity?: ?string}>  $measurements
     */
    public function preview(Order $order, array $measurements): CalculationResult
    {
        if ($order->isFinallyPriced()) {
            throw new DomainRuleViolation('The order is already finally priced.');
        }

        $items = $this->items($order);
        $unknown = array_diff(array_keys($measurements), $items->pluck('id')->all());

        if ($unknown !== []) {
            throw new DomainRuleViolation('One or more items do not belong to this order.');
        }

        return $this->run($order, $items->map(fn (OrderItem $item) => PricingLine::forOrderItem($item, 'preview', $measurements[$item->id] ?? null))->all());
    }

    /** @return array<string, mixed> estimate, final (or preview), difference, payment */
    public function describe(Order $order, ?CalculationResult $final = null, bool $isPreview = false): array
    {
        $estimate = $this->estimate($order);
        $final ??= $this->final($order);

        $payable = $order->payableTotal();
        $paid = (int) $order->paid_amount;

        return [
            'order_number' => $order->order_number,
            'estimate' => $estimate->toArray(),
            'final' => $final?->toArray(),
            'final_is_preview' => $final !== null && $isPreview,
            'finally_priced_at' => $order->final_priced_at?->toIso8601String(),
            'difference' => $final === null ? null : [
                'total' => $final->totals->total - $estimate->totals->total,
                'lines' => array_map(fn (array $p) => [
                    'order_item_id' => $p['line']->orderItemId,
                    'amount' => $p['amount'] - (int) $estimate->amountFor((int) $p['line']->orderItemId),
                ], $final->lines),
            ],
            'payment' => [
                'payable_total' => $payable,
                'payable_basis' => $order->isFinallyPriced() ? 'final' : 'estimate',
                'paid_amount' => $paid,
                'remaining_amount' => (int) $order->remaining_amount,
                'credit_amount' => (int) $order->credit_amount,
                'state' => OrderPaymentState::of($payable, $paid)->value,
            ],
        ];
    }

    /** @return Collection<int, OrderItem> */
    private function items(Order $order)
    {
        return $order->items()->get()->toBase();
    }

    /** @param list<PricingLine> $lines */
    private function run(Order $order, array $lines): CalculationResult
    {
        return $this->engine->calculate(array_values($lines), $order->discount_type, $order->discount_value, (int) $order->minimum_order_amount);
    }
}
