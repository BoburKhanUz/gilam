<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Models\Service;
use App\Models\ServicePrice;
use DateTimeInterface;

/**
 * Effective prices from the append-only history. A calculation resolves all
 * its prices once, in one query, before computing anything — a concurrent
 * price change can never mix two price states into one result.
 */
final class PriceResolver
{
    /**
     * The open (current) price of each service.
     *
     * @param  list<int>  $serviceIds
     * @return array<int, ServicePrice> keyed by service id; unpriced services are absent
     */
    public function current(array $serviceIds): array
    {
        return ServicePrice::query()
            ->whereIn('service_id', $serviceIds)
            ->whereNull('effective_to')
            ->get()
            ->keyBy('service_id')
            ->all();
    }

    /**
     * The price in effect at $at: effective_from <= $at < effective_to (or open).
     * Zero-length periods (several changes in one second) never match; the
     * latest row wins a tie.
     */
    public function at(Service $service, DateTimeInterface $at): ?ServicePrice
    {
        return ServicePrice::query()
            ->where('service_id', $service->id)
            ->where('effective_from', '<=', $at)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $at))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}
