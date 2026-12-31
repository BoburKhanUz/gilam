<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the platform works (docs/architecture/SERVICE_AREAS.md): regions and
 * districts are opened one by one, companies choose the districts they
 * serve, and customers of a closed district can ask to be told.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name_uz', 80);
            $table->string('name_ru', 80);
            $table->smallInteger('sort_order');
            $table->boolean('is_open')->default(false);
            // The last time it was opened (kept when it is closed again).
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('regions')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name_uz', 80);
            $table->string('name_ru', 80);
            $table->smallInteger('sort_order');
            $table->boolean('is_city')->default(false);
            $table->boolean('is_center')->default(false);
            $table->boolean('is_open')->default(false);
            $table->timestamp('opened_at')->nullable();
            // How many companies the district should have before it is opened.
            $table->smallInteger('required_factories');
            $table->timestamps();

            $table->unique(['region_id', 'code']);
        });
        DB::statement('ALTER TABLE districts ADD CONSTRAINT districts_required_factories_check CHECK (required_factories BETWEEN 1 AND 100)');

        Schema::create('factory_districts', function (Blueprint $table) {
            $table->foreignId('factory_id')->constrained('factories')->cascadeOnDelete();
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();

            $table->primary(['factory_id', 'district_id']);
            $table->index('district_id');
        });

        Schema::create('district_waitlist', function (Blueprint $table) {
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['district_id', 'user_id']);
        });

        // null: saved before the app asked for a district.
        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->foreignId('district_id')->nullable()->after('customer_profile_id')->index()->constrained('districts')->restrictOnDelete();
        });

        $this->insertAreas();
    }

    public function down(): void
    {
        Schema::table('customer_addresses', fn (Blueprint $table) => $table->dropConstrainedForeignId('district_id'));
        Schema::dropIfExists('district_waitlist');
        Schema::dropIfExists('factory_districts');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('regions');
    }

    private function insertAreas(): void
    {
        $now = now();
        $order = 0;

        foreach (require database_path('data/service_areas.php') as $code => $region) {
            $regionId = DB::table('regions')->insertGetId([
                'code' => $code, 'name_uz' => $region['uz'], 'name_ru' => $region['ru'],
                'sort_order' => ++$order, 'created_at' => $now, 'updated_at' => $now,
            ]);

            $rows = [];
            foreach ($region['districts'] as $district => [$uz, $ru]) {
                $center = $region['center'] === '*' || $region['center'] === $district;
                $rows[] = [
                    'region_id' => $regionId, 'code' => $district, 'name_uz' => $uz, 'name_ru' => $ru,
                    'sort_order' => count($rows) + 1, 'is_city' => str_ends_with($district, '-city'), 'is_center' => $center,
                    'required_factories' => $center ? 5 : 3, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            DB::table('districts')->insert($rows);
        }
    }
};
