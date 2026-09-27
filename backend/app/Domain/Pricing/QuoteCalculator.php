<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\DomainRuleViolation;
use App\Enums\DiscountType;
use App\Enums\ServiceKind;
use App\Models\Factory;
use App\Models\Service;

/**
 * Prices a list of requested services for one factory at its current prices
 * (public estimate and staff preview). Only the factory's own active, priced
 * services are accepted; the factory comes from the server (route / tenant),
 * never from the request body. Nothing is stored.
 */
final class QuoteCalculator
{
    public const MAX_ITEMS = 50;

    public function __construct(private readonly PriceResolver $prices, private readonly PricingEngine $engine) {}

    /**
     * @param  list<array{service_id: int, length?: ?string, width?: ?string, quantity?: ?string}>  $items
     */
    public function quote(Factory $factory, array $items, ?DiscountType $discountType = null, ?int $discountValue = null): CalculationResult
    {
        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw new DomainRuleViolation('A quote needs 1 to '.self::MAX_ITEMS.' items.');
        }

        $ids = array_values(array_unique(array_map(fn (array $item) => (int) $item['service_id'], $items)));

        // Explicit factory filter: the public estimate runs without a tenant context.
        $services = Service::query()
            ->where('factory_id', $factory->id)
            ->where('is_active', true)
            ->whereKey($ids)
            ->get()
            ->keyBy('id');

        if ($services->count() !== count($ids)) {
            throw new DomainRuleViolation('One or more services are not offered by this factory.');
        }

        $prices = $this->prices->current($ids);

        $lines = [];
        foreach ($items as $item) {
            $service = $services[(int) $item['service_id']];
            $price = $prices[$service->id] ?? throw new DomainRuleViolation("\"{$service->name}\" has no price yet.");

            if ($service->kind === ServiceKind::DELIVERY && ! $factory->accepts_delivery && ! $factory->accepts_pickup) {
                throw new DomainRuleViolation('This factory offers no pickup or delivery.');
            }

            $lines[] = PricingLine::forService($service, $price, $item['length'] ?? null, $item['width'] ?? null, $item['quantity'] ?? null);
        }

        if ($discountType !== null) {
            $undiscounted = $this->engine->calculate($lines, null, null, 0)->totals;
            PricingEngine::assertDiscountFits($discountType, $discountValue, $undiscounted->subtotal + $undiscounted->additionalTotal);
        }

        return $this->engine->calculate($lines, $discountType, $discountValue, (int) $factory->minimum_order_amount);
    }
}
