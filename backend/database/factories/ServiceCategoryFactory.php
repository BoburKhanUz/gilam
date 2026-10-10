<?php

namespace Database\Factories;

use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory as ModelFactory;

/** @extends ModelFactory<ServiceCategory> */
class ServiceCategoryFactory extends ModelFactory
{
    protected $model = ServiceCategory::class;

    public function definition(): array
    {
        $word = fake()->unique()->lexify('category_????????');

        return [
            'code' => $word,
            'name_uz' => ucfirst(str_replace('_', ' ', $word)).' (uz)',
            'name_ru' => ucfirst(str_replace('_', ' ', $word)).' (ru)',
            'icon_key' => null,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
