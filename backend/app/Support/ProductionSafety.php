<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Configuration that must never reach production (Phase 14, D9). Debug mode
 * renders exception details (SQL, paths, hosts) into API responses, so a
 * production environment with APP_DEBUG=true refuses to boot. Local,
 * testing and staging environments are unaffected.
 */
final class ProductionSafety
{
    public static function assertSafe(string $environment, bool $debug): void
    {
        if ($environment === 'production' && $debug) {
            throw new RuntimeException('APP_DEBUG must be false when APP_ENV=production: debug mode exposes internal details in responses.');
        }
    }
}
