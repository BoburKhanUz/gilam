<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 16b (decision Q10): TOTP two-factor authentication for the Super
 * Admin (docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md §2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Encrypted with APP_KEY (Laravel's encrypter); null = not set up.
            $table->text('two_factor_secret')->nullable();
            // Null while a new secret waits for its first code.
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // The newest 30-second step accepted: each code works once.
            $table->bigInteger('two_factor_last_used_step')->nullable();
        });

        Schema::create('two_factor_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // SHA-256 of the normalized code; the code itself is shown once.
            $table->char('code_hash', 64);
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'code_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('two_factor_recovery_codes');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_used_step']);
        });
    }
};
