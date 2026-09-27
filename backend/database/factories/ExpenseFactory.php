<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\Factory;
use Illuminate\Database\Eloquent\Factories\Factory as ModelFactory;

/** @extends ModelFactory<Expense> */
class ExpenseFactory extends ModelFactory
{
    protected $model = Expense::class;

    public function definition(): array
    {
        return [
            'factory_id' => Factory::factory(),
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'amount' => fake()->numberBetween(10, 500) * 1000,
            'spent_on' => fake()->dateTimeBetween('-30 days')->format('Y-m-d'),
            'created_by' => fn (array $attributes) => Factory::withoutGlobalScopes()->withTrashed()->find($attributes['factory_id'])->owner_id,
        ];
    }
}
