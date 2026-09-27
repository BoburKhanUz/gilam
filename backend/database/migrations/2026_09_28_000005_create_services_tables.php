<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configurable per factory (carpet/rug/blanket/mattress/sofa washing,
        // add-ons, pickup/delivery). Soft-deleted: order items reference them.
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->enum('kind', ['main', 'additional', 'delivery']);
            $table->enum('pricing_unit', ['sqm', 'piece', 'fixed']);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['factory_id', 'id']);
            $table->index(['factory_id', 'is_active']);
        });
        DB::statement('CREATE UNIQUE INDEX services_name_unique ON services (factory_id, lower(name)) WHERE deleted_at IS NULL');

        // Append-only price history. The open row (effective_to IS NULL) is the
        // current price; order items snapshot the row they were priced with.
        Schema::create('service_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id');
            $table->unsignedBigInteger('service_id');
            $table->bigInteger('amount');
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['factory_id', 'service_id'])->references(['factory_id', 'id'])->on('services')->restrictOnDelete();
            $table->unique(['service_id', 'id']);
            $table->index(['service_id', 'effective_from']);
        });
        DB::statement('ALTER TABLE service_prices ADD CONSTRAINT service_prices_amount_check CHECK (amount >= 0)');
        // >= : two changes within one second give a zero-length (but still
        // recorded) period; history order is by id.
        DB::statement('ALTER TABLE service_prices ADD CONSTRAINT service_prices_period_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        DB::statement('CREATE UNIQUE INDEX service_prices_one_current ON service_prices (service_id) WHERE effective_to IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('service_prices');
        Schema::dropIfExists('services');
    }
};
