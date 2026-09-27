<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalog of factory-scoped permissions (source of truth:
        // App\Enums\Permission, synced by PermissionSeeder). Per-employee
        // grants (Phase 5) will reference permissions.id.
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('group', 32)->index();
            $table->string('label', 128);
            $table->boolean('owner_only')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
