<?php

declare(strict_types=1);

namespace App\Domain\Directory;

use App\Models\Factory;
use App\Models\FactoryWorkingHour;
use Carbon\CarbonImmutable;

/** "Open now" in the business timezone. null = the factory has no schedule yet. */
final class OpeningHours
{
    public static function isOpenAt(Factory $factory, ?CarbonImmutable $at = null): ?bool
    {
        $hours = $factory->workingHours;

        if ($hours->isEmpty()) {
            return null;
        }

        $local = ($at ?? CarbonImmutable::now())->setTimezone((string) config('platform.business_timezone'));
        /** @var FactoryWorkingHour|null $today */
        $today = $hours->firstWhere('day_of_week', $local->dayOfWeekIso);

        if ($today === null || $today->is_closed) {
            return false;
        }

        $time = $local->format('H:i:s');

        return $time >= $today->opens_at && $time < $today->closes_at;
    }
}
