<?php

namespace Tests\Feature\Domain;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Orders\SetOrderDiscount;
use App\Domain\Pricing\ChangeServicePrice;
use App\Enums\DiscountType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ServicePrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

class OrderPricingTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    private function toMeasuring(Order $order): void
    {
        $change = new ChangeOrderStatus;
        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            $change->handle($order, $status);
        }
    }

    public function test_area_times_price_is_exact(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        $item = (new AddOrderItem)->handle($order, $wash, length: '3.15', width: '4.10');

        $this->assertSame('12.9150', $item->fresh()->estimated_quantity);
        $this->assertSame(154_980, $item->fresh()->estimated_amount);
        $this->assertSame(154_980, $order->fresh()->estimated_total);
    }

    public function test_twelve_square_metres_at_12000_is_144000(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        (new AddOrderItem)->handle($order, $wash, length: '3', width: '4');

        $this->assertSame(144_000, $order->fresh()->estimated_total);
    }

    public function test_full_example_with_disinfection_and_delivery_is_189980(): void
    {
        ['factory' => $factory, 'wash' => $wash, 'disinfection' => $disinfection, 'delivery' => $delivery] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory, delivery: true);

        $carpet = (new AddOrderItem)->handle($order, $wash, length: '3', width: '4');
        (new AddOrderItem)->handle($order, $disinfection, parent: $carpet);
        (new AddOrderItem)->handle($order, $delivery);

        $this->toMeasuring($order);
        (new RecordMeasurement)->handle($carpet, $factory->owner, length: '3.15', width: '4.10');
        $totals = (new FinalizeOrderPricing)->handle($order, $factory->owner);

        $this->assertSame([154_980, 20_000, 15_000, 0, 189_980], [
            $totals->subtotal, $totals->additionalTotal, $totals->deliveryTotal, $totals->discount, $totals->total,
        ]);
        $order->refresh();
        $this->assertSame(189_980, $order->final_total);
        // The estimate (12 m² → 144,000 + 20,000 + 15,000) is kept beside the final figures.
        $this->assertSame(179_000, $order->estimated_total);
        $this->assertSame('12.0000', $carpet->fresh()->estimated_quantity);
        $this->assertSame('12.9150', $carpet->fresh()->final_quantity);
        $this->assertNotNull($order->final_priced_at);
    }

    public function test_one_order_holds_multiple_items_of_different_units(): void
    {
        ['factory' => $factory, 'wash' => $wash, 'blanket' => $blanket] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        (new AddOrderItem)->handle($order, $wash, length: '3.15', width: '4.10');   // 154,980
        (new AddOrderItem)->handle($order, $wash, quantity: '8.5');                  // 102,000 (estimated area)
        (new AddOrderItem)->handle($order, $blanket, quantity: '2');                 //  70,000

        $this->assertSame(3, $order->items()->count());
        $this->assertSame(326_980, $order->fresh()->estimated_total);
    }

    public function test_historical_order_keeps_its_price_after_a_price_change(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $item = (new AddOrderItem)->handle($order, $wash, length: '3.15', width: '4.10');

        (new ChangeServicePrice)->handle($wash, 15_000, $factory->owner);

        $this->toMeasuring($order);
        (new RecordMeasurement)->handle($item, $factory->owner, length: '3.15', width: '4.10');
        (new FinalizeOrderPricing)->handle($order, $factory->owner);

        $this->assertSame(12_000, $item->fresh()->unit_price);
        $this->assertSame(154_980, $order->fresh()->final_total);
        $this->assertSame(15_000, $wash->fresh()->currentPrice->amount);

        // A new order uses the new price.
        $newOrder = $this->newOrder($factory);
        $this->assertSame(193_725, (new AddOrderItem)->handle($newOrder, $wash->fresh(), length: '3.15', width: '4.10')->estimated_amount);
    }

    public function test_price_change_keeps_the_full_history(): void
    {
        ['wash' => $wash] = $this->factoryWithCatalog();

        (new ChangeServicePrice)->handle($wash, 15_000);
        (new ChangeServicePrice)->handle($wash, 16_000);

        $this->assertSame([12_000, 15_000, 16_000], $wash->prices()->pluck('amount')->all());
        $this->assertSame(1, ServicePrice::where('service_id', $wash->id)->whereNull('effective_to')->count());
    }

    public function test_fixed_and_percent_discounts_never_touch_delivery_or_go_negative(): void
    {
        ['factory' => $factory, 'wash' => $wash, 'disinfection' => $disinfection, 'delivery' => $delivery] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory, delivery: true);
        (new AddOrderItem)->handle($order, $wash, length: '3', width: '4');   // 144,000
        (new AddOrderItem)->handle($order, $disinfection);                    //  20,000
        (new AddOrderItem)->handle($order, $delivery);                        //  15,000

        $this->assertSame(16_400, (new SetOrderDiscount)->handle($order, DiscountType::PERCENT, 1_000)->discount); // 10 % of 164,000
        $this->assertSame(162_600, $order->fresh()->estimated_total);

        // Phase 6 (PRICING_ENGINE.md E3): a fixed discount above cleaning + extras is refused, not capped.
        $full = (new SetOrderDiscount)->handle($order, DiscountType::FIXED, 164_000);
        $this->assertSame(164_000, $full->discount);
        $this->assertSame(15_000, $full->total); // only delivery remains

        foreach ([164_001, 999_999] as $tooMuch) {
            try {
                (new SetOrderDiscount)->handle($order, DiscountType::FIXED, $tooMuch);
                $this->fail("A discount of {$tooMuch} was accepted.");
            } catch (DomainRuleViolation) {
            }
        }
        $this->assertSame(164_000, $order->fresh()->estimated_discount);

        $this->assertSame(179_000, (new SetOrderDiscount)->handle($order, null)->total);
    }

    public function test_invalid_discounts_are_rejected(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        $this->expectException(DomainRuleViolation::class);
        (new SetOrderDiscount)->handle($order, DiscountType::PERCENT, 10_001);
    }

    public function test_final_pricing_requires_every_measurable_item_to_be_measured(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        (new AddOrderItem)->handle($order, $wash, length: '3', width: '4');
        $this->toMeasuring($order);

        $this->expectException(DomainRuleViolation::class);
        (new FinalizeOrderPricing)->handle($order, $factory->owner);
    }

    public function test_final_square_metre_measurement_needs_both_dimensions(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $item = (new AddOrderItem)->handle($order, $wash, quantity: '12');
        $this->toMeasuring($order);

        $this->expectException(DomainRuleViolation::class);
        (new RecordMeasurement)->handle($item, $factory->owner, quantity: '12.9');
    }

    public function test_items_cannot_be_added_after_final_pricing_and_inactive_services_cannot_be_ordered(): void
    {
        ['factory' => $factory, 'wash' => $wash, 'delivery' => $delivery] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory, delivery: true);
        (new AddOrderItem)->handle($order, $delivery);
        $this->toMeasuring($order);
        (new FinalizeOrderPricing)->handle($order, $factory->owner);

        try {
            (new AddOrderItem)->handle($order->fresh(), $wash, length: '2', width: '2');
            $this->fail('Item added after final pricing.');
        } catch (DomainRuleViolation) {
        }

        $wash->forceFill(['is_active' => false])->save();
        $this->expectException(DomainRuleViolation::class);
        (new AddOrderItem)->handle($this->newOrder($factory), $wash, length: '2', width: '2');
    }
}
