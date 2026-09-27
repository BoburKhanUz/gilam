<?php

namespace Database\Factories;

use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory as ModelFactory;

/**
 * A factory's customer record. Default: a phone/walk-in customer (no app user).
 *
 * @extends ModelFactory<FactoryCustomer>
 */
class FactoryCustomerFactory extends ModelFactory
{
    protected $model = FactoryCustomer::class;

    public function definition(): array
    {
        return [
            'factory_id' => Factory::factory(),
            'user_id' => null,
            'name' => fake()->name(),
            'phone' => '+99890'.fake()->unique()->numerify('#######'),
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id, 'name' => $user->name, 'phone' => $user->phone, 'source' => 'app']);
    }
}
