<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\BillingInterval;
use App\Enums\ExpenseCategory;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Enums\SubscriptionStatus;
use App\Models\District;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Permission as PermissionRecord;
use App\Models\Region;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * DEVELOPMENT DATA ONLY — refuses to run outside local/testing.
 *
 *   DEMO_USER_PASSWORD=... php artisan db:seed --class=DemoDataSeeder
 *
 * Every demo account uses DEMO_USER_PASSWORD (never hard-coded, never
 * documented). Accounts: owner@demo.local, employee.{a,b,c}@demo.local,
 * customer@demo.local. Plans here are examples; production plans are created
 * by the Super Admin.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoDataSeeder only runs in local/testing environments.');
        }

        $password = (string) config('platform.demo.user_password');

        if (strlen($password) < 8) {
            throw new RuntimeException('Set DEMO_USER_PASSWORD (8+ characters) to seed demo accounts.');
        }

        if (User::where('email', 'owner@demo.local')->exists()) {
            $this->command?->info('Demo data already present; skipped.');

            return;
        }

        $this->call([RoleSeeder::class, PermissionSeeder::class]);

        DB::transaction(function () use ($password) {
            $plans = $this->plans();
            $owner = $this->user('Demo Owner', 'owner@demo.local', '+998900000001', $password, 'factory_owner');

            $factory = new Factory([
                'legal_name' => 'Toza Gilam LLC', 'display_name' => 'Toza Gilam', 'phone' => '+998712000001',
                'email' => 'info@toza-gilam.demo', 'description' => 'Demo carpet-washing factory.',
                'address_line' => 'Tashkent, Chilonzor 7', 'latitude' => '41.285000', 'longitude' => '69.203000',
                'accepts_pickup' => true, 'accepts_delivery' => true, 'minimum_order_amount' => 50_000,
            ]);
            $factory->forceFill(['owner_id' => $owner->id])->save();

            // Tashkent city's Chilonzor and Yunusobod are open and served.
            $districts = District::query()->whereIn('code', ['chilonzor', 'yunusobod'])->get()->keyBy('code');
            Region::query()->where('code', 'tashkent-city')->update(['is_open' => true, 'opened_at' => now()]);
            District::query()->whereKey($districts->modelKeys())->update(['is_open' => true, 'opened_at' => now()]);
            $factory->districts()->attach($districts->modelKeys());

            foreach (range(1, 7) as $day) {
                $factory->workingHours()->create(['day_of_week' => $day, 'opens_at' => '09:00', 'closes_at' => '19:00', 'is_closed' => $day === 7]);
            }

            // Decision 2: employees get exactly what the owner grants.
            $this->employee($factory, 'Employee A', 'employee.a@demo.local', '+998900000011', $password, [Permission::ORDERS_VIEW, Permission::ORDERS_UPDATE, Permission::ORDERS_MEASURE]);
            $this->employee($factory, 'Employee B', 'employee.b@demo.local', '+998900000012', $password, [Permission::PAYMENTS_VIEW, Permission::PAYMENTS_CREATE]);
            $this->employee($factory, 'Employee C', 'employee.c@demo.local', '+998900000013', $password, [Permission::CUSTOMERS_VIEW, Permission::CUSTOMERS_UPDATE]);

            $services = [
                'carpet' => $this->service($factory, 'Carpet washing', ServiceKind::MAIN, PricingUnit::SQM, 12_000),
                'shaggy' => $this->service($factory, 'Shaggy carpet washing', ServiceKind::MAIN, PricingUnit::SQM, 18_000),
                'blanket' => $this->service($factory, 'Blanket washing', ServiceKind::MAIN, PricingUnit::PIECE, 35_000),
                'disinfection' => $this->service($factory, 'Disinfection', ServiceKind::ADDITIONAL, PricingUnit::FIXED, 20_000),
                'delivery' => $this->service($factory, 'Delivery', ServiceKind::DELIVERY, PricingUnit::FIXED, 15_000),
            ];

            $customerUser = $this->user('Demo Customer', 'customer@demo.local', '+998900000021', $password, 'customer');
            $profile = $customerUser->customerProfile()->create(['preferred_locale' => 'uz']);
            $profile->addresses()->make([
                'title' => 'Home', 'address_line' => 'Tashkent, Yunusobod 4, house 12', 'apartment' => '34', 'entrance' => '2',
                'floor' => '5', 'latitude' => '41.366000', 'longitude' => '69.289000',
            ])->forceFill(['is_default' => true, 'district_id' => $districts['yunusobod']->id])->save();

            $appCustomer = (new FactoryCustomer(['name' => $customerUser->name, 'phone' => $customerUser->phone]))
                ->forceFill(['factory_id' => $factory->id, 'user_id' => $customerUser->id, 'source' => 'app', 'created_by' => $owner->id]);
            $appCustomer->save();
            $walkIn = (new FactoryCustomer(['name' => 'Walk-in customer', 'phone' => '+998901234567', 'notes' => 'Calls in the morning']))
                ->forceFill(['factory_id' => $factory->id, 'created_by' => $owner->id]);
            $walkIn->save();

            $this->completedOrder($factory, $appCustomer, $owner, $services);
            $this->newAppOrder($appCustomer, $customerUser, $services);

            foreach ([
                [ExpenseCategory::ELECTRICITY, 450_000], [ExpenseCategory::WATER, 180_000],
                [ExpenseCategory::DETERGENT, 320_000], [ExpenseCategory::RENT, 3_000_000],
            ] as [$category, $amount]) {
                $factory->expenses()->make(['category' => $category, 'amount' => $amount, 'spent_on' => now()->toDateString()])
                    ->forceFill(['created_by' => $owner->id])->save();
            }

            (new Subscription)->forceFill([
                'factory_id' => $factory->id, 'subscription_plan_id' => $plans['BUSINESS']->id,
                'status' => SubscriptionStatus::TRIALING, 'price' => $plans['BUSINESS']->price,
                'billing_interval' => $plans['BUSINESS']->billing_interval, 'trial_ends_at' => now()->addDays(14),
                'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addDays(14),
            ])->save();
        });

        $this->call(DemoOrderScenariosSeeder::class);

        $this->command?->info('Demo data seeded (password: the DEMO_USER_PASSWORD you provided).');
    }

    /** @return array<string, SubscriptionPlan> */
    private function plans(): array
    {
        $plans = [];
        foreach ([['STARTER', 'Starter', 99_000, 2], ['BUSINESS', 'Business', 199_000, 10], ['PRO', 'Pro', 399_000, 50]] as $i => [$code, $name, $price, $employees]) {
            $plans[$code] = SubscriptionPlan::firstOrCreate(['code' => $code], [
                'name' => $name, 'price' => $price, 'billing_interval' => BillingInterval::MONTH, 'trial_days' => 14,
                'limits' => ['analytics' => $code !== 'STARTER', 'exports' => $code !== 'STARTER', 'advanced_reports' => $code !== 'STARTER', 'max_employees' => $employees],
                'sort_order' => $i,
            ]);
        }

        return $plans;
    }

    private function user(string $name, string $email, string $phone, string $password, string $role): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => $password]);
        $user->forceFill(['role' => $role, 'status' => 'active'])->save();

        return $user;
    }

    /** @param list<Permission> $permissions */
    private function employee(Factory $factory, string $name, string $email, string $phone, string $password, array $permissions): void
    {
        $employee = (new Employee(['position' => 'Staff', 'hired_on' => now()->subMonths(3)]))->forceFill([
            'factory_id' => $factory->id,
            'user_id' => $this->user($name, $email, $phone, $password, 'employee')->id,
            'created_by' => $factory->owner_id,
        ]);
        $employee->save();

        $employee->permissions()->attach(
            PermissionRecord::whereIn('key', array_column($permissions, 'value'))->pluck('id'),
            ['granted_by' => $factory->owner_id],
        );
    }

    private function service(Factory $factory, string $name, ServiceKind $kind, PricingUnit $unit, int $price): Service
    {
        $service = (new Service(['name' => $name, 'kind' => $kind, 'pricing_unit' => $unit]))
            ->forceFill(['factory_id' => $factory->id, 'created_by' => $factory->owner_id]);
        $service->save();

        (new ServicePrice)->forceFill([
            'factory_id' => $factory->id, 'service_id' => $service->id, 'amount' => $price,
            'effective_from' => now()->subMonth(), 'created_by' => $factory->owner_id,
        ])->save();

        return $service;
    }

    /** The worked example: 3.15 × 4.10 m² + disinfection + delivery = 189,980 UZS, fully paid. */
    private function completedOrder(Factory $factory, FactoryCustomer $customer, User $owner, array $services): void
    {
        $order = (new CreateOrder)->handle($customer, OrderSource::APP, $customer->user, deliveryRequired: true);
        $carpet = (new AddOrderItem)->handle($order, $services['carpet'], length: '3', width: '4');
        (new AddOrderItem)->handle($order, $services['disinfection'], parent: $carpet);
        (new AddOrderItem)->handle($order, $services['delivery']);

        $change = new ChangeOrderStatus;
        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            $change->handle($order, $status, $owner);
        }
        (new RecordMeasurement)->handle($carpet, $owner, length: '3.15', width: '4.10');
        (new FinalizeOrderPricing)->handle($order, $owner);
        app(OrderWorkflow::class)->confirmFinalPrice($order->fresh(), $customer->user); // the customer accepts the final price
        foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::DELIVERING, OrderStatus::COMPLETED] as $status) {
            $change->handle($order, $status, $owner);
        }

        (new RecordPayment)->handle($order, 100_000, PaymentMethod::CASH, $owner);
        (new RecordPayment)->handle($order, 89_980, PaymentMethod::CARD, $owner, reference: 'POS-0001');
    }

    private function newAppOrder(FactoryCustomer $customer, User $customerUser, array $services): void
    {
        $order = (new CreateOrder)->handle($customer, OrderSource::APP, $customerUser, pickupRequired: true);
        (new AddOrderItem)->handle($order, $services['shaggy'], length: '2', width: '3');
        (new AddOrderItem)->handle($order, $services['blanket'], quantity: '2');
    }
}
