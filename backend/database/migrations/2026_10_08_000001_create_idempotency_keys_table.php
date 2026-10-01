<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 15 (QF2, docs/architecture/PHASE_15_QA_FINAL.md §3): the results of
 * idempotent writes — order placement, order payments, subscription
 * payments. A row is committed in the same transaction as the write it
 * describes, so a key either has its stored result or never happened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            // Keys are the caller's: two users never share one.
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // The route name, e.g. v1.organization.orders.payments.store.
            $table->string('operation', 100);
            $table->string('key', 100);
            // sha256 of the operation, the route parameters and the body: the
            // same key with a different request is refused.
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('response_status');
            // Exactly the bytes first returned (text, not jsonb: replayed as is).
            $table->text('response_body');
            $table->timestamp('created_at');
            $table->timestamp('expires_at');

            $table->unique(['user_id', 'operation', 'key'], 'idempotency_keys_scope_unique');
            $table->index('expires_at');
        });
        DB::statement("ALTER TABLE idempotency_keys ADD CONSTRAINT idempotency_keys_key_check CHECK (key ~ '^[A-Za-z0-9_-]{16,100}$')");
        DB::statement('ALTER TABLE idempotency_keys ADD CONSTRAINT idempotency_keys_status_check CHECK (response_status BETWEEN 200 AND 299)');
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
