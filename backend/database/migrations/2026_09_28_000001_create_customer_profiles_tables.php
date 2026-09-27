<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The platform customer (1:1 with a CUSTOMER user). Name/phone/email
        // stay on users; factories never read this table directly.
        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('preferred_locale', 5)->default('uz');
            $table->timestamps();
        });
        DB::statement("ALTER TABLE customer_profiles ADD CONSTRAINT customer_profiles_locale_check CHECK (preferred_locale IN ('uz', 'ru', 'en'))");
        // Customers who registered before this table existed get a profile too.
        DB::statement("INSERT INTO customer_profiles (user_id, created_at, updated_at)
            SELECT id, NOW(), NOW() FROM users WHERE role = 'customer'");

        // Hard-deletable: orders keep their own snapshot of the address used.
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_profile_id')->index()->constrained('customer_profiles')->cascadeOnDelete();
            $table->string('title', 60);
            $table->string('address_line', 255);
            $table->string('apartment', 20)->nullable();
            $table->string('entrance', 20)->nullable();
            $table->string('floor', 10)->nullable();
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->string('delivery_notes', 500)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE customer_addresses ADD CONSTRAINT customer_addresses_coordinates_check CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)');
        DB::statement('CREATE UNIQUE INDEX customer_addresses_one_default ON customer_addresses (customer_profile_id) WHERE is_default');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customer_profiles');
    }
};
