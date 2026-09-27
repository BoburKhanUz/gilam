<?php

namespace Tests\Feature\Pricing;

use App\Domain\Audit\AuditAction;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\SetOrderDiscount;
use App\Domain\Pricing\OrderCalculation;
use App\Domain\Services\ManageService;
use App\Enums\DiscountType;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDomain;
use Tests\Concerns\BuildsPricingScenarios;
use Tests\TestCase;

class EstimateAndFinalCalculationTest extends TestCase
{
    use BuildsDomain, BuildsPricingScenarios, RefreshDatabase;

    public function test_estimate_is_kept_when_the_final_calculation_differs(): void
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder();
        $this->assertSame(123_200, $order->estimated_total);

        $this->measure($carpet, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $order->factory->owner);
        $order = $order->fresh();

        $this->assertSame(130_040, $order->final_total);
        $this->assertSame(123_200, $order->estimated_total, 'the estimate is never overwritten');
        $this->assertSame('7.3500', $carpet->fresh()->estimated_quantity);
        $this->assertSame('7.9200', $carpet->fresh()->final_quantity);
        $this->assertSame([88_200, 95_040], [$carpet->fresh()->estimated_amount, $carpet->fresh()->final_amount]);

        $view = $this->app->make(OrderCalculation::class)->describe($order);
        $this->assertSame(123_200, $view['estimate']['total']);
        $this->assertSame(130_040, $view['final']['total']);
        $this->assertSame(6_840, $view['difference']['total']);
        $this->assertSame(6_840, collect($view['difference']['lines'])->firstWhere('order_item_id', $carpet->id)['amount']);
        $this->assertSame('3.60', $view['final']['lines'][0]['length']);
        $this->assertSame('recorded', $view['final']['lines'][0]['measurement_source']);
        $this->assertSame(12_000, $view['final']['lines'][0]['unit_price']);
    }

    public function test_stored_totals_equal_the_engine_for_estimate_and_final(): void
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder();
        (new SetOrderDiscount)->handle($order, DiscountType::PERCENT, 750);
        $this->measure($carpet, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $order->factory->owner);
        $order = $order->fresh();
        $calc = $this->app->make(OrderCalculation::class);

        $estimate = $calc->estimate($order)->totals;
        $final = $calc->final($order)->totals;

        $this->assertSame([$order->estimated_subtotal, $order->estimated_additional_total, $order->estimated_delivery_total, $order->estimated_discount, $order->estimated_minimum_adjustment, $order->estimated_total],
            [$estimate->subtotal, $estimate->additionalTotal, $estimate->deliveryTotal, $estimate->discount, $estimate->minimumAdjustment, $estimate->total]);
        $this->assertSame([$order->final_subtotal, $order->final_discount, $order->final_minimum_adjustment, $order->final_total],
            [$final->subtotal, $final->discount, $final->minimumAdjustment, $final->total]);
        // 95,040 + 20,000 = 115,040; 7.5 % = 8,628; + 15,000 delivery
        $this->assertSame([8_628, 121_412], [$order->final_discount, $order->final_total]);
    }

    public function test_minimum_order_is_snapshotted_and_applied_to_both_calculations(): void
    {
        $catalog = $this->factoryWithCatalog();
        $catalog['factory']->forceFill(['minimum_order_amount' => 150_000])->save();
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder($catalog);

        // 88,200 + 20,000 = 108,200 < 150,000 → +41,800; delivery on top.
        $this->assertSame(150_000, $order->minimum_order_amount);
        $this->assertSame(41_800, $order->estimated_minimum_adjustment);
        $this->assertSame(165_000, $order->estimated_total);

        // A later change of the factory's minimum never touches this order.
        $catalog['factory']->forceFill(['minimum_order_amount' => 500_000])->save();
        $this->measure($carpet, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $order->factory->owner);
        $order = $order->fresh();

        $this->assertSame(150_000, $order->minimum_order_amount);
        $this->assertSame(34_960, $order->final_minimum_adjustment); // 150,000 − 115,040
        $this->assertSame(165_000, $order->final_total);

        // New orders take the new minimum.
        $this->assertSame(500_000, $this->newOrder($catalog['factory'])->minimum_order_amount);
    }

    public function test_orders_above_the_minimum_have_no_adjustment(): void
    {
        $catalog = $this->factoryWithCatalog();
        $catalog['factory']->forceFill(['minimum_order_amount' => 100_000])->save();
        ['order' => $order] = $this->estimatedOrder($catalog);

        $this->assertSame(0, $order->estimated_minimum_adjustment);
        $this->assertSame(123_200, $order->estimated_total);
    }

    public function test_a_valid_fixed_discount_is_capped_if_the_final_base_shrinks(): void
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder();
        (new SetOrderDiscount)->handle($order, DiscountType::FIXED, 100_000); // fits 108,200

        $this->measure($carpet, '1.00', '1.00'); // 12,000 + 20,000 = 32,000 base
        (new FinalizeOrderPricing)->handle($order->fresh(), $order->factory->owner);
        $order = $order->fresh();

        $this->assertSame(32_000, $order->final_discount);
        $this->assertSame(15_000, $order->final_total);
        $this->assertTrue($this->app->make(OrderCalculation::class)->describe($order)['final']['discount_capped']);
    }

    public function test_financial_changes_are_audited(): void
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder();
        $owner = $order->factory->owner;

        (new SetOrderDiscount)->handle($order, DiscountType::FIXED, 10_000, $owner);
        $this->measure($carpet, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $owner);

        $discount = AuditLog::where('action', AuditAction::ORDER_DISCOUNT_CHANGED->value)->sole();
        $this->assertSame($order->factory_id, $discount->factory_id);
        $this->assertEquals(['type' => 'fixed', 'value' => 10_000], $discount->metadata['to']);

        $priced = AuditLog::where('action', AuditAction::ORDER_FINAL_PRICED->value)->sole();
        $this->assertSame($owner->id, $priced->actor_id);
        $this->assertSame(113_200, $priced->metadata['estimated_total']);
        $this->assertSame(120_040, $priced->metadata['final_total']);
        $this->assertSame(6_840, $priced->metadata['difference']);
    }

    public function test_an_item_added_later_takes_the_price_current_then(): void
    {
        ['order' => $order, 'catalog' => $catalog] = $this->estimatedOrder();
        $this->app->make(ManageService::class)->changePrice($catalog['factory']->owner, $catalog['wash'], 15_000);

        $second = (new AddOrderItem)->handle($order->fresh(), $catalog['wash']->fresh(), length: '1.00', width: '1.00');

        $this->assertSame(15_000, $second->unit_price);
        $this->assertSame(12_000, $order->items()->orderBy('id')->first()->unit_price);
        $this->assertSame(123_200 + 15_000, $order->fresh()->estimated_total);
    }
}
