<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Pricing\ChangeServicePrice;
use App\Models\Factory;
use App\Models\OrderItem;
use App\Models\SubscriptionPlan;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

/**
 * The database itself rejects invalid data, even when application code is
 * bypassed (raw query builder writes, no global scopes, no domain actions).
 */
class DatabaseIntegrityTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    private function assertRejected(callable $write, string $constraint): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail("Write was accepted; expected [{$constraint}] to reject it.");
        } catch (QueryException $e) {
            $this->assertStringContainsString($constraint, $e->getMessage());
        }
    }

    /** @return array<string, mixed> a valid item row for $order/$service, overridable */
    private function itemRow(array $overrides = []): array
    {
        ['factory' => $factory, 'wash' => $wash] = $this->catalog ??= $this->factoryWithCatalog();
        $order = $this->order ??= $this->newOrder($factory);

        return array_merge([
            'factory_id' => $factory->id, 'order_id' => $order->id, 'service_id' => $wash->id,
            'service_price_id' => $wash->currentPrice->id, 'service_name' => 'Carpet washing',
            'kind' => 'main', 'pricing_unit' => 'sqm', 'unit_price' => 12_000,
            'estimated_length' => '3.15', 'estimated_width' => '4.10', 'estimated_quantity' => '12.915', 'estimated_amount' => 154_980,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);
    }

    private ?array $catalog = null;

    private $order = null;

    public function test_a_valid_raw_row_is_accepted(): void
    {
        DB::table('order_items')->insert($this->itemRow());

        $this->assertSame(1, OrderItem::count());
    }

    public function test_an_item_cannot_use_another_factorys_service(): void
    {
        $other = $this->factoryWithCatalog()['wash'];

        $this->assertRejected(
            fn () => DB::table('order_items')->insert($this->itemRow(['service_id' => $other->id, 'service_price_id' => $other->currentPrice->id])),
            'order_items_factory_id_service_id_foreign',
        );
    }

    public function test_an_item_cannot_snapshot_another_services_price(): void
    {
        $this->itemRow();
        $blanketPrice = $this->catalog['blanket']->currentPrice->id;

        $this->assertRejected(fn () => DB::table('order_items')->insert($this->itemRow(['service_price_id' => $blanketPrice])), 'order_items_service_id_service_price_id_foreign');
    }

    public function test_calculation_rules_are_enforced_by_the_database(): void
    {
        $this->assertRejected(fn () => DB::table('order_items')->insert($this->itemRow(['estimated_amount' => 154_981])), 'order_items_amount_check');
        // 13 m² priced consistently, but 3.15 × 4.10 is 12.915, not 13.
        $this->assertRejected(fn () => DB::table('order_items')->insert($this->itemRow(['estimated_quantity' => '13', 'estimated_amount' => 156_000])), 'order_items_area_check');
        $this->assertRejected(fn () => DB::table('order_items')->insert($this->itemRow(['unit_price' => -1, 'estimated_amount' => -13])), 'order_items_values_check'); // arithmetic consistent, but negative
    }

    public function test_php_and_postgresql_round_exact_halves_identically(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        (new ChangeServicePrice)->handle($wash, 12_500);

        // 0.0002 m² × 12,500 = 2.5 UZS exactly: PHP computes 3, and the database
        // check round(quantity × unit_price) must agree or the insert fails.
        $item = (new AddOrderItem)->handle($this->newOrder($factory), $wash->fresh(), quantity: '0.0002');

        $this->assertSame(3, $item->fresh()->estimated_amount);
        $this->assertSame('3', (string) DB::selectOne('SELECT round(0.0002 * 12500) AS v')->v);
    }

    public function test_order_totals_must_add_up_and_never_go_negative(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        $this->assertRejected(fn () => DB::table('orders')->where('id', $order->id)->update(['estimated_subtotal' => 100, 'estimated_total' => 99]), 'orders_estimated_total_check');
        $this->assertRejected(fn () => DB::table('orders')->where('id', $order->id)->update(['paid_amount' => -1]), 'orders_amounts_check');
        $this->assertRejected(fn () => DB::table('orders')->where('id', $order->id)->update(['estimated_discount' => 1, 'estimated_total' => -1]), 'orders_amounts_check');
        $this->assertRejected(fn () => DB::table('orders')->where('id', $order->id)->update(['final_total' => 5]), 'orders_final_complete_check');
    }

    public function test_an_order_cannot_reference_another_factorys_customer(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $foreignCustomer = FactoryCustomerFactory::new()->create();

        $this->assertRejected(
            fn () => DB::table('orders')->where('id', $order->id)->update(['factory_customer_id' => $foreignCustomer->id]),
            'orders_factory_id_factory_customer_id_foreign',
        );
    }

    public function test_a_payment_cannot_be_booked_to_another_factory(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $otherFactory = Factory::factory()->create();

        $this->assertRejected(fn () => DB::table('payments')->insert([
            'factory_id' => $otherFactory->id, 'order_id' => $order->id, 'type' => 'payment', 'method' => 'cash',
            'status' => 'completed', 'amount' => 1000, 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]), 'payments_factory_id_order_id_foreign');
    }

    public function test_uniqueness_rules(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();

        $this->assertRejected(fn () => DB::table('service_prices')->insert([
            'factory_id' => $factory->id, 'service_id' => $wash->id, 'amount' => 1, 'effective_from' => now(), 'created_at' => now(),
        ]), 'service_prices_one_current');

        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $this->assertRejected(fn () => FactoryCustomerFactory::new()->for($factory)->create(['phone' => $customer->phone]), 'factory_customers_phone_unique');

        $employee = $this->employeeOf($factory);
        $this->assertRejected(fn () => $this->employeeOf(Factory::factory()->create())->forceFill(['user_id' => $employee->user_id])->save(), 'employees_one_factory_per_user');

        $this->assertRejected(fn () => Factory::factory()->create(['owner_id' => $factory->owner_id]), 'factories_one_per_owner');
    }

    public function test_only_one_live_subscription_per_factory(): void
    {
        $factory = Factory::factory()->withoutSubscription()->create();
        $plan = SubscriptionPlan::factory()->create();
        $row = fn (string $status) => [
            'factory_id' => $factory->id, 'subscription_plan_id' => $plan->id, 'status' => $status, 'price' => $plan->price,
            'billing_interval' => 'month', 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonth(),
            'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('subscriptions')->insert($row('expired'));
        DB::table('subscriptions')->insert($row('active'));
        $this->assertRejected(fn () => DB::table('subscriptions')->insert($row('trialing')), 'subscriptions_one_live_per_factory');
        $this->assertSame($plan->id, $factory->currentSubscription->subscription_plan_id);
    }

    public function test_foreign_keys_reject_dangling_references_and_unknown_enum_values(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);

        $this->assertRejected(fn () => DB::table('employee_permissions')->insert([
            'employee_id' => $this->employeeOf($factory)->id, 'permission_id' => 999_999, 'granted_by' => $factory->owner_id,
        ]), 'employee_permissions_permission_id_foreign');
        $this->assertRejected(fn () => DB::table('orders')->where('id', $order->id)->update(['status' => 'teleported']), 'orders_status_check');
        $this->assertRejected(fn () => DB::table('expenses')->insert([
            'factory_id' => $factory->id, 'category' => 'yacht', 'amount' => 1, 'spent_on' => now(), 'created_by' => $factory->owner_id,
        ]), 'expenses_category_check');
    }

    public function test_history_bearing_records_cannot_be_hard_deleted_while_referenced(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        (new AddOrderItem)->handle($this->newOrder($factory), $wash, length: '2', width: '2');

        // Priced, ordered services, factories with data and their users are all referenced (restrict).
        $this->assertRejected(fn () => DB::table('services')->where('id', $wash->id)->delete(), 'violates foreign key constraint');
        $this->assertRejected(fn () => DB::table('factories')->where('id', $factory->id)->delete(), 'violates foreign key constraint');
        $this->assertRejected(fn () => DB::table('users')->where('id', $factory->owner_id)->delete(), 'violates foreign key constraint');
        $this->assertSame(1, OrderItem::count());
    }
}
