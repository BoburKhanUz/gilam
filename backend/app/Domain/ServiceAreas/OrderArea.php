<?php

declare(strict_types=1);

namespace App\Domain\ServiceAreas;

use App\Domain\DomainRuleViolation;
use App\Models\District;
use App\Models\Factory;

/**
 * The last word on where an app order may go: the district is open and the
 * company serves it, whatever the app showed before.
 */
final class OrderArea
{
    /**
     * @param  int|null  $districtId  null: the address names no district (saved before districts existed);
     *                                refused once platform.service_areas.district_required is on
     */
    public function assertServed(Factory $factory, ?int $districtId): void
    {
        if ($districtId === null) {
            if (config('platform.service_areas.district_required')) {
                throw new DomainRuleViolation('Choose the district of the address first.', DomainRuleViolation::DISTRICT_REQUIRED);
            }

            return;
        }

        if (! District::query()->served()->whereKey($districtId)->exists()) {
            throw new DomainRuleViolation('The service is not open in this district yet.', DomainRuleViolation::DISTRICT_NOT_OPEN);
        }

        if (! $factory->districts()->whereKey($districtId)->exists()) {
            throw new DomainRuleViolation('This factory does not serve this district.', DomainRuleViolation::DISTRICT_NOT_SERVED);
        }
    }
}
