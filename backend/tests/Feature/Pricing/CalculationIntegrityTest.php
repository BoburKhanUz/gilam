<?php

namespace Tests\Feature\Pricing;

use App\Domain\Orders\FinalizeOrderPricing;
use App\Models\OrderItem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsDomain;
use Tests\Concerns\BuildsPricingScenarios;
use Tests\TestCase;

/** PostgreSQL itself protects snapshots, finished calculations and the formulas. */
class CalculationIntegrityTest extends TestCase
{
    use BuildsDomain, BuildsPricingScenarios, RefreshDatabase;

    private function refused(string $sql, array $bindings, string $expected): void
    {
        try {
            DB::transaction(fn () => DB::update($sql, $bindings)); // savepoint
            $this->fail("Accepted: {$sql}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    public function test_price_snapshot_columns_never_change(): void
    {
        ['carpet' => $carpet] = $this->estimatedOrder();

        foreach (['unit_price = 1', "service_name = 'Cheap'", 'service_price_id = service_price_id + 1000', "pricing_unit = 'piece'"] as $set) {
            $this->refused("UPDATE order_items SET {$set} WHERE id = ?", [$carpet->id], 'immutable');
        }

        $this->expectException(LogicException::class);
        $carpet->forceFill(['unit_price' => 1])->save();
    }

    public function test_a_finally_priced_order_is_frozen(): void
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder();
        $this->measure($carpet, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $order->factory->owner);

        $this->refused('UPDATE orders SET final_total = final_total + 1, final_subtotal = final_subtotal + 1 WHERE id = ?', [$order->id], 'immutable');
        $this->refused('UPDATE orders SET estimated_total = 1, estimated_subtotal = 1, estimated_additional_total = 0, estimated_delivery_total = 0 WHERE id = ?', [$order->id], 'immutable');
        $this->refused("UPDATE orders SET discount_type = 'fixed', discount_value = 1 WHERE id = ?", [$order->id], 'immutable');
        $this->refused('UPDATE order_items SET final_length = 1, final_width = 1, final_quantity = 1, final_amount = unit_price WHERE id = ?', [$carpet->id], 'cannot change');

        // Operational fields still move (e.g. payments, status).
        $this->assertSame(1, DB::update('UPDATE orders SET paid_amount = 1000 WHERE id = ?', [$order->id]));
    }

    public function test_the_minimum_snapshot_never_changes(): void
    {
        ['order' => $order] = $this->estimatedOrder();

        $this->refused('UPDATE orders SET minimum_order_amount = 500000 WHERE id = ?', [$order->id], 'immutable');
    }

    public function test_formula_checks_include_the_minimum_adjustment(): void
    {
        ['order' => $order] = $this->estimatedOrder();

        // A total that ignores the adjustment, or an adjustment not reaching the minimum exactly.
        $this->refused('UPDATE orders SET estimated_minimum_adjustment = 5, estimated_total = estimated_total + 5 WHERE id = ?', [$order->id], 'orders_minimum_check');
        $this->refused('UPDATE orders SET estimated_total = estimated_total + 1 WHERE id = ?', [$order->id], 'orders_estimated_total_check');
        $this->refused('UPDATE orders SET estimated_minimum_adjustment = -1, estimated_total = estimated_total - 1 WHERE id = ?', [$order->id], 'orders_minimum_check');
        $this->refused('UPDATE order_items SET estimated_amount = estimated_amount + 1 WHERE id = ?', [$order->items()->first()->id], 'order_items_amount_check');
        $this->refused('UPDATE orders SET paid_amount = -1 WHERE id = ?', [$order->id], 'orders_amounts_check');
    }

    public function test_items_cannot_move_between_orders(): void
    {
        ['carpet' => $carpet] = $this->estimatedOrder();
        $other = $this->newOrder($carpet->order->factory);

        $this->refused('UPDATE order_items SET order_id = ? WHERE id = ?', [$other->id, $carpet->id], 'immutable');
        $this->assertSame($carpet->order_id, OrderItem::withoutGlobalScopes()->find($carpet->id)->order_id);
    }
}
