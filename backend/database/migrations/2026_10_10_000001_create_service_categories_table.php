<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The platform-wide service catalogue (carpet washing, blanket washing,
        // …) the customer app browses by. Managed by the Super Admin; never
        // deleted (services reference it), only deactivated.
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name_uz', 120);
            $table->string('name_ru', 120);
            $table->string('icon_key', 60)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
        DB::statement("ALTER TABLE service_categories ADD CONSTRAINT service_categories_code_check CHECK (code ~ '^[a-z][a-z0-9_]{1,39}$')");

        // A factory maps each of its services to (at most) one category.
        // Existing services stay unmapped (NULL) until the factory chooses.
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('factory_id')
                ->constrained('service_categories')->restrictOnDelete();
            $table->index(['category_id', 'factory_id']);
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex(['category_id', 'factory_id']);
            $table->dropConstrainedForeignId('category_id');
        });
        Schema::dropIfExists('service_categories');
    }
};
