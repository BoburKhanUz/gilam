<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configured by the Super Admin — nothing hard-coded. Never deleted;
        // retired with is_active = false.
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->bigInteger('price');
            $table->enum('billing_interval', ['month', 'year']);
            $table->smallInteger('trial_days')->default(0);
            $table->jsonb('limits')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_values_check CHECK (price >= 0 AND trial_days >= 0)');

        // The factory is the paying platform customer. Price and interval are
        // snapshots of the plan when subscribed. Never deleted; expiry never
        // removes factory data.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->enum('status', ['trialing', 'active', 'past_due', 'cancelled', 'expired']);
            $table->bigInteger('price');
            $table->enum('billing_interval', ['month', 'year']);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_starts_at');
            $table->timestamp('current_period_ends_at');
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['factory_id', 'status']);
            $table->index(['status', 'current_period_ends_at']);
        });
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_values_check CHECK (
            price >= 0 AND current_period_ends_at > current_period_starts_at)');
        DB::statement("CREATE UNIQUE INDEX subscriptions_one_live_per_factory ON subscriptions (factory_id)
            WHERE status IN ('trialing', 'active', 'past_due')");
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
