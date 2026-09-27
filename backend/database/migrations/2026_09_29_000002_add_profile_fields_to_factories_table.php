<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factories', function (Blueprint $table) {
            $table->string('secondary_phone', 16)->nullable()->after('phone');
            $table->string('city', 80)->nullable()->after('address_line');
            $table->string('district', 80)->nullable()->after('city');
            // Owner setting: an active factory can pause new orders without
            // being suspended by the platform.
            $table->boolean('accepts_orders')->default(true)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('factories', function (Blueprint $table) {
            $table->dropColumn(['secondary_phone', 'city', 'district', 'accepts_orders']);
        });
    }
};
