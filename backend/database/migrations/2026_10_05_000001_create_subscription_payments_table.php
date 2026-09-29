<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11: the ledger of subscription payments (manual / internal,
     * decision D3 — no gateway). Append-only: never updated or deleted.
     * docs/architecture/SUBSCRIPTION_SAAS.md §5.
     */
    public function up(): void
    {
        // A payment row must name a subscription of its own factory.
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unique(['factory_id', 'id'], 'subscriptions_factory_id_id_unique');
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id');
            $table->unsignedBigInteger('subscription_id');
            $table->bigInteger('amount');
            $table->enum('method', ['cash', 'card', 'bank_transfer', 'online']);
            $table->string('reference', 100)->nullable();
            $table->timestamp('paid_at');
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('factory_id')->references('id')->on('factories')->restrictOnDelete();
            $table->foreign(['factory_id', 'subscription_id'])->references(['factory_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->index(['factory_id', 'paid_at']);
            $table->index('paid_at');
            $table->index('subscription_id');
        });
        DB::statement('ALTER TABLE subscription_payments ADD CONSTRAINT subscription_payments_values_check CHECK (
            amount > 0 AND period_ends_at > period_starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropUnique('subscriptions_factory_id_id_unique');
        });
    }
};
