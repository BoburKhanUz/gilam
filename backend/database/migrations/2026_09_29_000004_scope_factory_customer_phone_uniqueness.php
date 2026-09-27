<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Phone uniqueness applies to a factory's manual (walk-in) records only.
     * A platform customer's linked record may share a phone with a walk-in
     * record: they are merged only when the customer's phone is verified,
     * otherwise anyone registering with that number could see the walk-in's
     * history (docs/architecture/FACTORY_MANAGEMENT.md, F4).
     */
    public function up(): void
    {
        DB::statement('DROP INDEX factory_customers_phone_unique');
        DB::statement('CREATE UNIQUE INDEX factory_customers_phone_unique ON factory_customers (factory_id, phone)
            WHERE user_id IS NULL AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX factory_customers_phone_unique');
        DB::statement('CREATE UNIQUE INDEX factory_customers_phone_unique ON factory_customers (factory_id, phone) WHERE deleted_at IS NULL');
    }
};
