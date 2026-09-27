<?php

namespace Database\Factories;

use App\Enums\FactoryStatus;
use App\Models\Factory;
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

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => FactoryStatus::SUSPENDED]);
    }
}
