<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalog of account types (source of truth: App\Enums\UserRole).
        // users.role references it so the database itself rejects unknown roles.
        Schema::create('roles', function (Blueprint $table) {
            $table->string('key', 32)->primary();
            $table->string('label', 64);
            $table->timestamps();
        });

        // Users cannot exist without these rows, so they ship with the schema
        // (literal values: migrations must not depend on code that may change).
        // RoleSeeder keeps labels in sync with the enum afterwards.
        DB::table('roles')->insert([
            ['key' => 'super_admin', 'label' => 'Super Admin', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'factory_owner', 'label' => 'Factory Owner', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'employee', 'label' => 'Employee', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'customer', 'label' => 'Customer', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Identity and authentication only. Factory membership, customer and
        // employee profile data live in their own tables (Phase 3+).
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // E.164, e.g. +998901234567. Primary identifier for customers and staff.
            $table->string('phone', 16)->nullable()->unique();
            // Lower-cased. Optional for customers; used by Super Admins.
            $table->string('email')->nullable()->unique();
            $table->string('password');
            $table->string('role', 32)->index();
            $table->foreign('role')->references('key')->on('roles')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('status', 16)->default('active')->index();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('roles');
    }
};
