<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Factory customer search is a substring match (name, phone digits,
     * e-mail). A trigram GIN index lets PostgreSQL answer ILIKE '%term%'
     * without scanning every tenant's rows. pg_trgm ships with PostgreSQL
     * and is a trusted extension (no superuser needed).
     */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX factory_customers_search_trgm ON factory_customers
            USING gin (name gin_trgm_ops, phone gin_trgm_ops, email gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS factory_customers_search_trgm');
        // The extension is left installed: other objects may depend on it.
    }
};
