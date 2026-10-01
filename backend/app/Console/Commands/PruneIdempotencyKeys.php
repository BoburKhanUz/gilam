<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hourly retention (Phase 15, QF2): idempotent results are kept 24 hours
 * (EnsureIdempotency::KEEP_HOURS); after that a key no longer replays and
 * its row is deleted. Business records are never touched.
 */
class PruneIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:prune';

    protected $description = 'Delete stored idempotent results past their 24-hour retention';

    public function handle(): int
    {
        $deleted = DB::table('idempotency_keys')->where('expires_at', '<=', now())->delete();

        $this->info("Idempotency keys deleted: {$deleted}");

        return self::SUCCESS;
    }
}
