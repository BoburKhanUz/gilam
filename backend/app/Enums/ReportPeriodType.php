<?php

declare(strict_types=1);

namespace App\Enums;

/** Report period presets (docs/architecture/FINANCE_ANALYTICS.md §6.3). */
enum ReportPeriodType: string
{
    case TODAY = 'today';
    case WEEK = 'week';
    case MONTH = 'month';
    case QUARTER = 'quarter';
    case YEAR = 'year';
    case CUSTOM = 'custom';

    /** @return list<string> the calendar presets (everything but custom) */
    public static function presets(): array
    {
        return array_values(array_map(fn (self $t) => $t->value, array_filter(self::cases(), fn (self $t) => $t !== self::CUSTOM)));
    }
}
