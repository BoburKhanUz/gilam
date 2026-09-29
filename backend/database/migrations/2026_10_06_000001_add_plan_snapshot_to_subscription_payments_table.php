<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 12 (docs/architecture/SUPER_ADMIN_WEB.md, decision D4): the plan in
     * force when a subscription payment was recorded. Set on every new
     * payment. Payments recorded before this migration keep NULL = "plan not
     * recorded": a plan change keeps the same subscription row, so their plan
     * at payment time cannot be known and is not guessed.
     */
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->foreignId('subscription_plan_id')->nullable()->after('subscription_id')
                ->constrained('subscription_plans')->restrictOnDelete();
            $table->index(['subscription_plan_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropIndex(['subscription_plan_id', 'paid_at']);
            $table->dropConstrainedForeignId('subscription_plan_id');
        });
    }
};
