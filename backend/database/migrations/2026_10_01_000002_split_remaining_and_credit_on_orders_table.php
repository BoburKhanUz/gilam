<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * remaining_amount never goes negative any more; money owed back to the
     * customer (final amount below a prepayment) is its own figure,
     * credit_amount (docs/architecture/PRICING_ENGINE.md §8). Both generated.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP COLUMN remaining_amount');
        DB::statement('ALTER TABLE orders
            ADD COLUMN remaining_amount bigint GENERATED ALWAYS AS (GREATEST(COALESCE(final_total, estimated_total) - paid_amount, 0)) STORED,
            ADD COLUMN credit_amount bigint GENERATED ALWAYS AS (GREATEST(paid_amount - COALESCE(final_total, estimated_total), 0)) STORED');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP COLUMN credit_amount, DROP COLUMN remaining_amount');
        DB::statement('ALTER TABLE orders
            ADD COLUMN remaining_amount bigint GENERATED ALWAYS AS (COALESCE(final_total, estimated_total) - paid_amount) STORED');
    }
};
