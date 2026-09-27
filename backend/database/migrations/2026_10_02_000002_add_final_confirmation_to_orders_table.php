<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Final-price confirmation (ORDER_MANAGEMENT.md O1) and status consistency:
     * a confirmation needs a final price; processing states need a final
     * price; completed / cancelled / rejected carry their timestamps.
     * (Confirmation before washing is a domain rule: orders completed before
     * Phase 7 were never asked for one.)
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE orders
            ADD COLUMN final_confirmed_at timestamp(0) without time zone NULL,
            ADD COLUMN final_confirmed_by bigint NULL REFERENCES users (id) ON DELETE RESTRICT');

        foreach ([
            'orders_final_confirmation_check' => '(final_confirmed_at IS NULL) = (final_confirmed_by IS NULL)
                AND (final_confirmed_at IS NULL OR final_priced_at IS NOT NULL)',
            'orders_status_consistency_check' => "(status NOT IN ('washing', 'drying', 'ready', 'delivering', 'completed') OR final_priced_at IS NOT NULL)
                AND (status <> 'completed' OR completed_at IS NOT NULL)
                AND (status NOT IN ('cancelled', 'rejected') OR cancelled_at IS NOT NULL)",
        ] as $name => $expression) {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_consistency_check');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_final_confirmation_check');
        DB::statement('ALTER TABLE orders DROP COLUMN final_confirmed_by, DROP COLUMN final_confirmed_at');
    }
};
