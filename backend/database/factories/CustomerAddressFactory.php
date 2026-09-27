<?php

namespace Database\Factories;

use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CustomerAddress> */
class CustomerAddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_profile_id' => CustomerProfile::factory(),
            'title' => fake()->randomElement(['Home', 'Work', 'Parents']),
            'address_line' => fake()->streetAddress(),
            'apartment' => (string) fake()->numberBetween(1, 120),
            'entrance' => (string) fake()->numberBetween(1, 6),
            'floor' => (string) fake()->numberBetween(1, 12),
            'latitude' => fake()->randomFloat(6, 41.20, 41.40),
            'longitude' => fake()->randomFloat(6, 69.15, 69.40),
            'is_default' => false,
        ];
    }
}
