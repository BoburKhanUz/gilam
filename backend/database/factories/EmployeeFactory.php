<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory as ModelFactory;

/**
 * An employee with ZERO permissions (Decision 2) — grant explicitly.
 *
 * @extends ModelFactory<Employee>
 */
class EmployeeFactory extends ModelFactory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'factory_id' => Factory::factory(),
            'user_id' => User::factory()->employee(),
            'position' => fake()->randomElement(['Washer', 'Measurer', 'Driver', 'Manager']),
            'status' => EmployeeStatus::ACTIVE,
            // Created by the owner of the employee's factory.
            'created_by' => fn (array $attributes) => Factory::withoutGlobalScopes()->withTrashed()->find($attributes['factory_id'])->owner_id,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => EmployeeStatus::INACTIVE]);
    }
}
