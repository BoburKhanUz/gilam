<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A factory's own record of a customer (CRM). user_id is null for
        // phone/walk-in customers of manual orders. Soft-deleted: orders keep
        // pointing at it.
        Schema::create('factory_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 16);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['factory_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX factory_customers_phone_unique ON factory_customers (factory_id, phone) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX factory_customers_user_unique ON factory_customers (factory_id, user_id)
            WHERE user_id IS NOT NULL AND deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_customers');
    }
};
