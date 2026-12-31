<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A customer's stars for a completed order (BUSINESS_RULES.md §18). The
 * customer is the order's: nothing about them is stored twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id');
            // One review per order, also when two requests arrive together.
            $table->unsignedBigInteger('order_id')->unique();
            $table->smallInteger('rating');
            $table->timestamp('created_at')->useCurrent();

            // The reviewed order must belong to the same factory.
            $table->foreign(['factory_id', 'order_id'])->references(['factory_id', 'id'])->on('orders')->restrictOnDelete();
            // A factory's average and count are read from the index alone.
            $table->index(['factory_id', 'rating']);
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
