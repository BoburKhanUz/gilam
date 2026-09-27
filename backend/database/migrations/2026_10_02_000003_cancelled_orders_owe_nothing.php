<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A cancelled or rejected order owes nothing: remaining is 0 and whatever
     * was paid is credit to refund (ORDER_MANAGEMENT.md O4). Payments are
     * never deleted. Otherwise as in Phase 6.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP COLUMN credit_amount, DROP COLUMN remaining_amount');
        DB::statement("ALTER TABLE orders
            ADD COLUMN remaining_amount bigint GENERATED ALWAYS AS (CASE WHEN status IN ('cancelled', 'rejected') THEN 0
                ELSE GREATEST(COALESCE(final_total, estimated_total) - paid_amount, 0) END) STORED,
            ADD COLUMN credit_amount bigint GENERATED ALWAYS AS (CASE WHEN status IN ('cancelled', 'rejected') THEN paid_amount
                ELSE GREATEST(paid_amount - COALESCE(final_total, estimated_total), 0) END) STORED");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP COLUMN credit_amount, DROP COLUMN remaining_amount');
        DB::statement('ALTER TABLE orders
            ADD COLUMN remaining_amount bigint GENERATED ALWAYS AS (GREATEST(COALESCE(final_total, estimated_total) - paid_amount, 0)) STORED,
            ADD COLUMN credit_amount bigint GENERATED ALWAYS AS (GREATEST(paid_amount - COALESCE(final_total, estimated_total), 0)) STORED');
    }
};
