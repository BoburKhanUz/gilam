<?php

namespace Database\Factories;

use App\Enums\BillingInterval;
use App\Enums\FactoryStatus;
use App\Enums\PlanFeature;
use App\Enums\SubscriptionStatus;
use App\Models\Factory;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory as ModelFactory;

/**
 * A carpet-washing business (tenant) with its own FACTORY_OWNER user.
 *
 * @extends ModelFactory<Factory>
 */
class FactoryFactory extends ModelFactory
{
    protected $model = Factory::class;

    public function definition(): array
    {
        return [
            'owner_id' => User::factory()->factoryOwner(),
            'legal_name' => fake()->company().' LLC',
            'display_name' => fake()->company(),
            'phone' => '+99871'.fake()->unique()->numerify('#######'),
            'email' => fake()->unique()->companyEmail(),
            'address_line' => fake()->streetAddress(),
            // Around Tashkent.
            'latitude' => fake()->randomFloat(6, 41.20, 41.40),
            'longitude' => fake()->randomFloat(6, 69.15, 69.40),
            'status' => FactoryStatus::ACTIVE,
            'accepts_pickup' => true,
            'accepts_delivery' => true,
            'minimum_order_amount' => 0,
        ];
    }

    /**
     * Every factory gets a running subscription on an all-features,
     * unlimited plan, so tests exercise the business rules; subscription
     * tests opt out (withoutSubscription) or set their own.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Factory $factory) {
            $plan = SubscriptionPlan::query()->firstOrCreate(['code' => self::TEST_PLAN], [
                'name' => 'Test (all features)',
                'price' => 100_000,
                'billing_interval' => BillingInterval::MONTH,
                'trial_days' => 0,
                'limits' => [...array_fill_keys(array_map(fn (PlanFeature $f) => $f->value, PlanFeature::flags()), true), 'max_employees' => null],
            ]);

            // Test fixture: written outside any tenant context a test left behind.
            $subscription = (new Subscription)->forceFill([
                'factory_id' => $factory->id,
                'subscription_plan_id' => $plan->id,
                'status' => SubscriptionStatus::ACTIVE,
                'price' => $plan->price,
                'billing_interval' => $plan->billing_interval,
                'current_period_starts_at' => now()->subDay(),
                'current_period_ends_at' => now()->addYear(),
            ]);
            Subscription::withoutEvents(fn () => $subscription->save());
        });
    }

    public const TEST_PLAN = 'TEST_ALL_FEATURES';

    /** No subscription at all (state `none`: read-only, decision D1). */
    public function withoutSubscription(): static
    {
        return $this->afterCreating(fn (Factory $factory) => Subscription::withoutGlobalScopes()->where('factory_id', $factory->id)->delete());
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => FactoryStatus::SUSPENDED]);
    }
}
