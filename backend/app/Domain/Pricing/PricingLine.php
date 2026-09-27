<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\ServicePrice;

/**
 * One line to price: the service snapshot, its resolved unit price and a
 * normalized measurement. Prices always come from the server (a resolved
 * ServicePrice or an order item's snapshot) — never from a client.
 */
final readonly class PricingLine
{
    private function __construct(
        public int $serviceId,
        public ?int $servicePriceId,
        public string $serviceName,
        public ServiceKind $kind,
        public PricingUnit $pricingUnit,
        public int $unitPrice,
        public ?string $length,
        public ?string $width,
        public string $quantity,
        public ?int $orderItemId = null,
        public ?string $measurementSource = null,
    ) {}

    /** A new line for a service at its resolved price (quotes). */
    public static function forService(Service $service, ServicePrice $price, ?string $length, ?string $width, ?string $quantity): self
    {
        [$length, $width, $quantity] = Measurement::normalize($service->pricing_unit, $length, $width, $quantity);

        return new self($service->id, $price->id, $service->name, $service->kind, $service->pricing_unit, $price->amount,
            $length, $width, $quantity);
    }

    /**
     * An order item priced from its own snapshot, with a measurement:
     * the given one, else the recorded final one, else the estimate.
     *
     * @param  'estimate'|'final'|'preview'  $stage
     * @param  array{length?: ?string, width?: ?string, quantity?: ?string}|null  $given
     */
    public static function forOrderItem(OrderItem $item, string $stage, ?array $given = null): self
    {
        [$source, $length, $width, $quantity] = match (true) {
            $stage === 'estimate' => ['estimate', $item->estimated_length, $item->estimated_width, $item->estimated_quantity],
            $given !== null => ['given', $given['length'] ?? null, $given['width'] ?? null, $given['quantity'] ?? null],
            $item->isMeasured() => ['recorded', $item->final_length, $item->final_width, $item->final_quantity],
            $item->pricing_unit === PricingUnit::FIXED => ['fixed', null, null, null],
            $stage === 'final' => ['recorded', null, null, null],
            default => ['estimate', $item->estimated_length, $item->estimated_width, $item->estimated_quantity],
        };

        // Stored sides already normalized; an area-only sqm line keeps its area.
        if ($length !== null && $width !== null) {
            $quantity = null;
        }

        // numeric(12,4) columns read back as "2.0000": a stored piece count is whole.
        if ($item->pricing_unit === PricingUnit::PIECE && $quantity !== null && str_contains($quantity, '.')) {
            $quantity = rtrim(rtrim($quantity, '0'), '.');
        }

        [$length, $width, $quantity] = Measurement::normalize($item->pricing_unit, $length, $width, $quantity);

        return new self($item->service_id, $item->service_price_id, $item->service_name, $item->kind, $item->pricing_unit,
            $item->unit_price, $length, $width, $quantity, $item->id, $source);
    }
}
