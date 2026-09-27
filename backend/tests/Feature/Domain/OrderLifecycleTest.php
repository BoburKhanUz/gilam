<?php

namespace Tests\Feature\Domain;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    private function move(Order $order, OrderStatus ...$statuses): void
    {
        foreach ($statuses as $status) {
            // Phase 7 (ORDER_MANAGEMENT.md O1): washing needs the confirmed final price.
            if ($status === OrderStatus::WASHING && $order->fresh()->isFinallyPriced()) {
                app(OrderWorkflow::class)->confirmFinalPrice($order->fresh(), $order->factory->owner);
            }

            // Phase 7: cancelling / rejecting needs a reason.
            $reason = in_array($status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true) ? 'Test reason' : null;
            (new ChangeOrderStatus)->handle($order, $status, $order->factory->owner, $reason);
        }
    }

    public function test_full_lifecycle_with_pickup_and_delivery_is_recorded_in_history(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory, pickup: true, delivery: true);
        $item = (new AddOrderItem)->handle($order, $wash, length: '3', width: '4');

        $this->move($order, OrderStatus::ACCEPTED, OrderStatus::PICKUP, OrderStatus::RECEIVED, OrderStatus::MEASURING);
        (new RecordMeasurement)->handle($item, $factory->owner, length: '3.15', width: '4.10');
        (new FinalizeOrderPricing)->handle($order, $factory->owner);
        $this->move($order, OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::DELIVERING, OrderStatus::COMPLETED);

        $history = $order->statusHistory()->get();
        // Final pricing (Phase 8 feed) and the final-price confirmation (Phase 7) are measuring → measuring events.
        $this->assertSame(
            [null, 'pending', 'accepted', 'pickup', 'received', 'measuring', 'measuring', 'measuring', 'washing', 'drying', 'ready', 'delivering'],
            $history->map(fn ($h) => $h->from_status?->value)->all(),
        );
        $this->assertSame(
            ['pending', 'accepted', 'pickup', 'received', 'measuring', 'measuring', 'measuring', 'washing', 'drying', 'ready', 'delivering', 'completed'],
            $history->map(fn ($h) => $h->to_status->value)->all(),
        );
        $this->assertSame(['final_priced', 'final_price_confirmed'], [$history[5]->metadata['event'], $history[6]->metadata['event']]);
        $this->assertSame($order->fresh()->final_total, $history[5]->metadata['final_total']);
        $this->assertTrue($history->skip(1)->every(fn ($h) => $h->changed_by === $factory->owner_id && $h->created_at !== null));
        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->completed_at);
    }

    public function test_drop_off_and_collection_skip_pickup_and_delivery(): void
    {
        // A fixed-price extra (Phase 7: a delivery charge needs pickup or delivery).
        ['factory' => $factory, 'disinfection' => $fixed] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        (new AddOrderItem)->handle($order, $fixed);

        $this->move($order, OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING);
        (new FinalizeOrderPricing)->handle($order, $factory->owner);
        $this->move($order, OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::COMPLETED);

        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
    }

    public static function invalidTransitions(): array
    {
        return [
            'pending → completed' => [[], OrderStatus::COMPLETED],
            'pending → washing' => [[], OrderStatus::WASHING],
            'accepted → ready' => [[OrderStatus::ACCEPTED], OrderStatus::READY],
            'rejected is terminal' => [[OrderStatus::REJECTED], OrderStatus::ACCEPTED],
            'cancelled is terminal' => [[OrderStatus::CANCELLED], OrderStatus::PENDING],
            'no pickup on a drop-off order' => [[OrderStatus::ACCEPTED], OrderStatus::PICKUP],
            'washing before final pricing' => [[OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING], OrderStatus::WASHING],
        ];
    }

    /** @param list<OrderStatus> $path */
    #[DataProvider('invalidTransitions')]
    public function test_invalid_transitions_are_rejected_and_not_recorded(array $path, OrderStatus $to): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $this->move($order, ...$path);
        $before = $order->statusHistory()->count();

        try {
            (new ChangeOrderStatus)->handle($order, $to);
            $this->fail("Transition to {$to->value} was accepted.");
        } catch (DomainRuleViolation) {
        }

        $this->assertSame($before, $order->statusHistory()->count());
        $this->assertSame(end($path) ?: OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_pickup_orders_must_be_picked_up_and_delivery_orders_delivered(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory, pickup: true);
        $this->move($order, OrderStatus::ACCEPTED);

        $this->expectException(DomainRuleViolation::class);
        (new ChangeOrderStatus)->handle($order, OrderStatus::RECEIVED);
    }

    public function test_rejection_and_cancellation_record_reason_and_time(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        (new ChangeOrderStatus)->handle($order, OrderStatus::REJECTED, $factory->owner, 'Fully booked this week');

        $this->assertSame('Fully booked this week', $order->fresh()->cancellation_reason);
        $this->assertNotNull($order->fresh()->cancelled_at);
        $this->assertSame('Fully booked this week', $order->statusHistory()->get()->last()->note);
    }

    public function test_every_status_has_a_documented_transition_set(): void
    {
        foreach (OrderStatus::cases() as $status) {
            foreach ($status->allowedTransitions() as $next) {
                $this->assertNotSame($status, $next);
            }
        }

        $this->assertSame([OrderStatus::COMPLETED, OrderStatus::CANCELLED, OrderStatus::REJECTED],
            array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isTerminal())));
    }
}
