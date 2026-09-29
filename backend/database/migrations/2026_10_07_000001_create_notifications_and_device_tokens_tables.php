<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13 (docs/architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md §11,
 * §18): stored notification history with server read state, and the FCM
 * device tokens of signed-in sessions.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel's database-notification shape (uuid, notifiable, type, data,
        // read_at) plus the tenant tag and the idempotency key.
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 64);
            $table->morphs('notifiable');
            // The factory the event belongs to (null: none). A tag for
            // isolation checks and support — recipients are always one user.
            $table->foreignId('factory_id')->nullable()->constrained('factories')->restrictOnDelete();
            // What produced it, e.g. order_status_history:123 — one row per
            // source and recipient, however often the event is delivered.
            $table->string('source_key', 100);
            // Event parameters only (identifiers and the values the text
            // needs); never phones, addresses or other people's data.
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['notifiable_type', 'notifiable_id', 'source_key'], 'notifications_recipient_source_unique');
            $table->index(['notifiable_type', 'notifiable_id', 'created_at'], 'notifications_recipient_created_index');
            $table->index('created_at');
            $table->index('factory_id');
        });
        // Unread counts per recipient stay an index scan.
        DB::statement('CREATE INDEX notifications_unread_index ON notifications (notifiable_type, notifiable_id) WHERE read_at IS NULL');

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // The Sanctum session that registered it: logout, password change
            // and suspension delete the session, and with it the device.
            $table->foreignId('personal_access_token_id')->nullable()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('token', 512)->unique();
            $table->string('platform', 16);
            $table->string('locale', 5);
            $table->timestamp('last_used_at');
            $table->timestamps();

            $table->index('user_id');
            $table->index('last_used_at');
        });
        DB::statement("ALTER TABLE device_tokens ADD CONSTRAINT device_tokens_platform_check CHECK (platform IN ('android', 'ios', 'web'))");
        DB::statement("ALTER TABLE device_tokens ADD CONSTRAINT device_tokens_locale_check CHECK (locale IN ('uz', 'ru'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('notifications');
    }
};
