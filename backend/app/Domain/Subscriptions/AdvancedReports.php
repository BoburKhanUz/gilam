<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Domain\Reports\ReportPeriod;
use App\Enums\PlanFeature;
use App\Enums\ReportPeriodType;

/**
 * Decision D5: today, week and month (and custom periods up to 31 days) are
 * basic reporting; quarter, year and longer custom periods need the plan's
 * `advanced_reports` feature.
 */
final class AdvancedReports
{
    public const BASIC_MAX_DAYS = 31;

    public static function requires(ReportPeriod $period): bool
    {
        return match ($period->type) {
            ReportPeriodType::QUARTER, ReportPeriodType::YEAR => true,
            ReportPeriodType::CUSTOM => $period->days() > self::BASIC_MAX_DAYS,
            default => false,
        };
    }

    /** @throws SubscriptionAccessDenied when the period needs a feature the plan lacks */
    public static function authorize(ReportPeriod $period, Entitlements $entitlements): void
    {
        if (self::requires($period) && ! $entitlements->allows(PlanFeature::ADVANCED_REPORTS)) {
            throw SubscriptionAccessDenied::feature(PlanFeature::ADVANCED_REPORTS);
        }
    }
}
