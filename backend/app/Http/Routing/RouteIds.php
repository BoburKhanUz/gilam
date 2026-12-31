<?php

declare(strict_types=1);

namespace App\Http\Routing;

/**
 * Numeric record ids in API paths (Phase 14, D1). A value that is not a
 * positive integer of at most 18 digits — every such number fits a
 * PostgreSQL bigint and a PHP int — never matches a route, so it is a 404
 * before any query runs (never a 500 from the database or an int overflow).
 */
final class RouteIds
{
    public const PATTERN = '[1-9][0-9]{0,17}';

    /** Every numeric id parameter used by the API routes. */
    public const PARAMETERS = ['address', 'customer', 'district', 'employee', 'expense', 'factory', 'item', 'order', 'owner', 'plan', 'region', 'service'];

    /** @return array<string, string> */
    public static function patterns(): array
    {
        return array_fill_keys(self::PARAMETERS, self::PATTERN);
    }
}
