<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Factory-side customer data (docs/architecture/CUSTOMER_MANAGEMENT.md):
     * contact e-mail, the factory's own address for the customer, where the
     * record came from, and the per-factory relationship status.
     * Financial totals are deliberately NOT columns: they are derived from orders.
     */
    public function up(): void
    {
        Schema::table('factory_customers', function (Blueprint $table) {
            $table->string('email')->nullable()->after('phone');
            $table->string('address_line', 255)->nullable()->after('email');
            $table->decimal('latitude', 9, 6)->nullable()->after('address_line');
            $table->decimal('longitude', 9, 6)->nullable()->after('latitude');
            $table->string('source', 16)->default('manual')->after('longitude');
            $table->string('status', 16)->default('active')->after('source');
            $table->timestamp('blocked_at')->nullable()->after('status');
            $table->string('blocked_reason', 500)->nullable()->after('blocked_at');

            $table->index(['factory_id', 'status']);
        });

        // Records linked to an app account were created by the customer's own order.
        DB::statement("UPDATE factory_customers SET source = 'app' WHERE user_id IS NOT NULL");

        foreach ([
            'factory_customers_source_check' => "source IN ('manual', 'app')",
            'factory_customers_status_check' => "status IN ('active', 'blocked')",
            'factory_customers_blocked_check' => "(status = 'blocked') = (blocked_at IS NOT NULL)",
            'factory_customers_coordinates_check' => '(latitude IS NULL) = (longitude IS NULL)
                AND (latitude IS NULL OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))',
        ] as $name => $expression) {
            DB::statement("ALTER TABLE factory_customers ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        foreach (['source', 'status', 'blocked', 'coordinates'] as $check) {
            DB::statement("ALTER TABLE factory_customers DROP CONSTRAINT factory_customers_{$check}_check");
        }

        Schema::table('factory_customers', function (Blueprint $table) {
            $table->dropIndex(['factory_id', 'status']);
            $table->dropColumn(['email', 'address_line', 'latitude', 'longitude', 'source', 'status', 'blocked_at', 'blocked_reason']);
        });
    }
};
