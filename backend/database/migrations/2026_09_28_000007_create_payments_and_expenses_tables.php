<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Revenue side. The ledger: rows are never deleted and amounts never
        // edited; corrections are refunds or status changes.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id');
            $table->unsignedBigInteger('order_id');
            $table->enum('type', ['payment', 'refund'])->default('payment');
            $table->enum('method', ['cash', 'card', 'bank_transfer', 'online']);
            $table->enum('status', ['pending', 'completed', 'failed', 'cancelled']);
            $table->bigInteger('amount');
            $table->string('reference', 100)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['factory_id', 'order_id'])->references(['factory_id', 'id'])->on('orders')->restrictOnDelete();
            $table->index('order_id');
            $table->index(['factory_id', 'paid_at']);
            $table->index(['factory_id', 'status']);
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_paid_at_check CHECK (status <> 'completed' OR paid_at IS NOT NULL)");

        // Cost side — never mixed with customer payments. Soft-deleted so a
        // mistaken entry leaves reports but stays traceable.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->restrictOnDelete();
            $table->enum('category', ['electricity', 'water', 'gas', 'rent', 'salary', 'detergent', 'transport',
                'equipment_repair', 'advertising', 'other']);
            $table->bigInteger('amount');
            $table->date('spent_on');
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['factory_id', 'spent_on']);
            $table->index(['factory_id', 'category']);
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('payments');
    }
};
