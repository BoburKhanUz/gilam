<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A user working for one factory. Created only by that factory's owner
        // (created_by). Soft-deleted so employment history survives.
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('position', 100)->nullable();
            $table->date('hired_on')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['factory_id', 'id']);
            $table->index(['factory_id', 'status']);
        });
        // One current employment per user (initial architecture: one factory).
        DB::statement('CREATE UNIQUE INDEX employees_one_factory_per_user ON employees (user_id) WHERE deleted_at IS NULL');

        // Explicit grants only — a new employee has none (Phase 3, Decision 2).
        Schema::create('employee_permissions', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['employee_id', 'permission_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_permissions');
        Schema::dropIfExists('employees');
    }
};
