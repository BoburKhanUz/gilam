<?php

namespace Database\Factories;

use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\Factory;
use App\Models\Service;
use App\Models\ServicePrice;
use Illuminate\Database\Eloquent\Factories\Factory as ModelFactory;

/** @extends ModelFactory<Service> */
class ServiceFactory extends ModelFactory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'factory_id' => Factory::factory(),
            'name' => fake()->unique()->words(3, true),
            'kind' => ServiceKind::MAIN,
            'pricing_unit' => PricingUnit::SQM,
            'is_active' => true,
        ];
    }

    public function kind(ServiceKind $kind, PricingUnit $unit): static
    {
        return $this->state(fn () => ['kind' => $kind, 'pricing_unit' => $unit]);
    }

    /** Opens a real price-history row (the service's current price). */
    public function priced(int $amount): static
    {
        return $this->afterCreating(function (Service $service) use ($amount) {
            $price = new ServicePrice;
            $price->forceFill([
                'factory_id' => $service->factory_id,
                'service_id' => $service->id,
                'amount' => $amount,
                'effective_from' => now()->subDay(),
            ])->save();
        });
    }
}
