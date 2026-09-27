<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Pricing\ChangeServicePrice;
use App\Models\CustomerProfile;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Tenancy\FactoryMembershipResolver;
use Database\Factories\CustomerAddressFactory;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

/** Behaviour documented in docs/database/DATABASE_DESIGN.md §5. */
class SoftDeleteTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    public function test_deleted_service_disappears_from_the_catalog_but_old_items_keep_it(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $item = (new AddOrderItem)->handle($this->newOrder($factory), $wash, length: '2', width: '2');

        $wash->delete();

        $this->assertNull(Service::find($wash->id));
        $this->assertTrue($item->fresh()->service->trashed());
        $this->assertSame('Carpet washing', $item->fresh()->service_name);
        $this->assertSame(48_000, $item->fresh()->estimated_amount);
    }

    public function test_deleted_factory_is_hidden_restorable_and_keeps_its_orders(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        $factory->delete();

        $this->assertNull(Factory::find($factory->id));
        $this->assertNull($this->app->make(FactoryMembershipResolver::class)->resolve($factory->owner));
        $this->assertNotNull(Order::find($order->id));

        $factory->restore();
        $this->assertNotNull($this->app->make(FactoryMembershipResolver::class)->resolve($factory->owner));
    }

    public function test_deleted_factory_customer_leaves_orders_intact(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $order = $this->newOrder($factory, $customer);

        $customer->delete();

        $this->assertNull(FactoryCustomer::find($customer->id));
        $this->assertSame($customer->id, $order->fresh()->factoryCustomer->id);
        // The phone can be reused by a new record once the old one is deleted.
        $this->assertNotNull(FactoryCustomerFactory::new()->for($factory)->create(['phone' => $customer->phone]));
    }

    public function test_deleted_expense_leaves_totals_but_stays_traceable(): void
    {
        $factory = Factory::factory()->create();
        ExpenseFactory::new()->for($factory)->create(['amount' => 100_000]);
        $mistake = ExpenseFactory::new()->for($factory)->create(['amount' => 999_000]);

        $mistake->forceFill(['deleted_by' => $factory->owner_id])->save();
        $mistake->delete();

        $this->assertSame(100_000, (int) Expense::where('factory_id', $factory->id)->sum('amount'));
        $this->assertSame($factory->owner_id, Expense::withTrashed()->find($mistake->id)->deleted_by);
    }

    public function test_orders_and_price_history_are_never_deleted(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $oldPrice = $wash->currentPrice;
        (new ChangeServicePrice)->handle($wash, 15_000);

        foreach ([$order, $oldPrice] as $record) {
            try {
                $record->delete();
                $this->fail(class_basename($record).' was deleted.');
            } catch (LogicException) {
            }
        }

        $this->assertNotNull(Order::find($order->id));
    }

    public function test_deleting_a_customer_address_keeps_the_orders_snapshot(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $customer = User::factory()->customer()->create();
        $address = CustomerAddressFactory::new()->for(CustomerProfile::factory()->for($customer))->create(['address_line' => 'Amir Temur 1']);
        $order = $this->newOrder($factory, FactoryCustomerFactory::new()->for($factory)->forUser($customer)->create(), pickup: true);
        $order->forceFill(['pickup_address_id' => $address->id, 'pickup_address' => $address->toSnapshot($customer->phone)])->save();

        $address->delete();

        $order->refresh();
        $this->assertNull($order->pickup_address_id);
        $this->assertSame('Amir Temur 1', $order->pickup_address['address_line']);
        $this->assertSame($customer->phone, $order->pickup_address['contact_phone']);
    }
}
