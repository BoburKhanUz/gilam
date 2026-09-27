<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\DomainRuleViolation;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only way a price changes: close the current price row and open a new
 * one. Existing order items keep the snapshot they were priced with.
 */
final class ChangeServicePrice
{
    public function handle(Service $service, int $amount, ?User $by = null): ServicePrice
    {
        if ($amount < 0) {
            throw new DomainRuleViolation('A price cannot be negative.');
        }

        return DB::transaction(function () use ($service, $amount, $by) {
            // Serializes concurrent changes of this service's price: the second
            // waits here, then closes the period the first one opened.
            Service::query()->withoutGlobalScopes()->whereKey($service->id)->lockForUpdate()->first();
            $now = now();

            ServicePrice::query()
                ->where('service_id', $service->id)
                ->whereNull('effective_to')
                ->lockForUpdate()
                ->update(['effective_to' => $now]);

            $price = new ServicePrice;
            $price->forceFill([
                'factory_id' => $service->factory_id,
                'service_id' => $service->id,
                'amount' => $amount,
                'effective_from' => $now,
                'created_by' => $by?->id,
            ])->save();

            $service->unsetRelation('currentPrice');

            return $price;
        });
    }
}
