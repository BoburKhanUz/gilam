<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Payments\RecordPayment;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\CustomerProfile;
use App\Models\Factory;
use App\Models\Order;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Factories\CustomerAddressFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

class RelationshipsTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    public function test_factory_owner_employees_and_services(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $employee = $this->employeeOf($factory);

        $this->assertTrue($factory->owner->is($factory->owner()->first()));
        $this->assertTrue($factory->owner->ownedFactory->is($factory));
        $this->assertSame([$employee->id], $factory->employees->pluck('id')->all());
        $this->assertTrue($employee->user->employment->is($employee));
        $this->assertSame($factory->owner_id, $employee->created_by);
        $this->assertCount(4, $factory->services);
        $this->assertTrue($factory->services->every(fn ($s) => $s->currentPrice !== null));
    }

    public function test_customer_profile_addresses_and_orders_across_factories(): void
    {
        $customer = User::factory()->customer()->create();
        $profile = CustomerProfile::factory()->for($customer)->create();
        CustomerAddressFactory::new()->for($profile)->count(2)->create();
        [$a, $b] = [$this->factoryWithCatalog()['factory'], $this->factoryWithCatalog()['factory']];
        $orderA = $this->newOrder($a, FactoryCustomerFactory::new()->for($a)->forUser($customer)->create());
        $orderB = $this->newOrder($b, FactoryCustomerFactory::new()->for($b)->forUser($customer)->create());

        $this->assertTrue($customer->customerProfile->is($profile));
        $this->assertCount(2, $profile->addresses);
        $this->assertEqualsCanonicalizing([$orderA->id, $orderB->id], Order::forCustomer($customer)->pluck('id')->all());
    }

    public function test_order_items_and_payments(): void
    {
        ['factory' => $factory, 'wash' => $wash, 'disinfection' => $disinfection] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $carpet = (new AddOrderItem)->handle($order, $wash, length: '2', width: '3');
        $addOn = (new AddOrderItem)->handle($order, $disinfection, parent: $carpet);
        (new RecordPayment)->handle($order, 10_000, PaymentMethod::CASH);

        $this->assertSame([$carpet->id, $addOn->id], $order->items->pluck('id')->all());
        $this->assertTrue($addOn->parent->is($carpet));
        $this->assertSame([$addOn->id], $carpet->children->pluck('id')->all());
        $this->assertTrue($carpet->servicePrice->is($wash->currentPrice));
        $this->assertCount(1, $order->payments);
        $this->assertTrue($order->payments->first()->order->is($order));
    }

    public function test_order_numbers_are_customer_facing_and_unique(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();

        $numbers = collect(range(1, 3))->map(fn () => $this->newOrder($factory)->order_number);

        $this->assertCount(3, $numbers->unique());
        $numbers->each(fn ($n) => $this->assertMatchesRegularExpression('/^GW-'.now()->year.'-\d{6,}$/', $n));
    }

    public function test_factory_subscription_snapshots_the_plan_price(): void
    {
        $factory = Factory::factory()->withoutSubscription()->create();
        $plan = SubscriptionPlan::factory()->create(['price' => 199_000]);
        $subscription = new Subscription;
        $subscription->forceFill([
            'factory_id' => $factory->id, 'subscription_plan_id' => $plan->id, 'status' => SubscriptionStatus::TRIALING,
            'price' => $plan->price, 'billing_interval' => $plan->billing_interval,
            'trial_ends_at' => now()->addDays(14), 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonth(),
        ])->save();

        $plan->update(['price' => 249_000]);

        $this->assertTrue($factory->currentSubscription->is($subscription));
        $this->assertSame(199_000, $factory->currentSubscription->price);
        $this->assertSame(249_000, $factory->currentSubscription->plan->price);
    }
}
