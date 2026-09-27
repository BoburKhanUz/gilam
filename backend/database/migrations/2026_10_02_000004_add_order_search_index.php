<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Order-number search is a substring match (e.g. "000123"): trigram index (pg_trgm, Phase 5). */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX orders_order_number_trgm ON orders USING gin (order_number gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS orders_order_number_trgm');
    }
};
