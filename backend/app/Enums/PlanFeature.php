<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The catalogue of plan features (docs/architecture/SUBSCRIPTION_SAAS.md §6).
 * A plan stores its values in subscription_plans.limits; application code
 * asks for a feature, never for a plan code. Flags are false when absent;
 * a missing limit means unlimited.
 */
enum PlanFeature: string
{
    case ANALYTICS = 'analytics';
    case EXPORTS = 'exports';
    case ADVANCED_REPORTS = 'advanced_reports';
    case MAX_EMPLOYEES = 'max_employees';

    public function isLimit(): bool
    {
        return $this === self::MAX_EMPLOYEES;
    }

    /** @return list<self> */
    public static function flags(): array
    {
        return array_values(array_filter(self::cases(), fn (self $f) => ! $f->isLimit()));
    }

    /** @return list<self> */
    public static function limits(): array
    {
        return array_values(array_filter(self::cases(), fn (self $f) => $f->isLimit()));
    }
}
