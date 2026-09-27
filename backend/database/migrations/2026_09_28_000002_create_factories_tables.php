<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The tenant. Soft-deleted: its orders/finances must survive removal.
        Schema::create('factories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('legal_name');
            $table->string('display_name', 120);
            $table->string('phone', 16);
            $table->string('email')->nullable();
            $table->text('description')->nullable();
            $table->string('address_line')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active')->index();
            $table->boolean('accepts_pickup')->default(false);
            $table->boolean('accepts_delivery')->default(false);
            $table->bigInteger('minimum_order_amount')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement('ALTER TABLE factories ADD CONSTRAINT factories_coordinates_check CHECK (
            (latitude IS NULL AND longitude IS NULL)
            OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))');
        DB::statement('ALTER TABLE factories ADD CONSTRAINT factories_minimum_order_amount_check CHECK (minimum_order_amount >= 0)');
        // One (non-deleted) factory per owner in the initial architecture.
        DB::statement('CREATE UNIQUE INDEX factories_one_per_owner ON factories (owner_id) WHERE deleted_at IS NULL');
        // Nearby search: bounding box over located, active factories.
        DB::statement("CREATE INDEX factories_location_index ON factories (latitude, longitude)
            WHERE deleted_at IS NULL AND status = 'active' AND latitude IS NOT NULL");

        Schema::create('factory_working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->cascadeOnDelete();
            $table->smallInteger('day_of_week'); // ISO 8601: Monday = 1
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestamps();

            $table->unique(['factory_id', 'day_of_week']);
        });
        DB::statement('ALTER TABLE factory_working_hours ADD CONSTRAINT factory_working_hours_day_check CHECK (day_of_week BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE factory_working_hours ADD CONSTRAINT factory_working_hours_times_check CHECK (
            is_closed OR (opens_at IS NOT NULL AND closes_at IS NOT NULL AND opens_at < closes_at))');
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_working_hours');
        Schema::dropIfExists('factories');
    }
};
