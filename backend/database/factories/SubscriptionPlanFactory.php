<?php

namespace Database\Factories;

use App\Enums\BillingInterval;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SubscriptionPlan> */
class SubscriptionPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('PLAN_????')),
            'name' => fake()->words(2, true),
            'price' => 199_000,
            'billing_interval' => BillingInterval::MONTH,
            'trial_days' => 14,
            'limits' => ['max_employees' => 5],
            'is_active' => true,
        ];
    }
}
