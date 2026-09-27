<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Idempotently syncs the roles catalog with App\Enums\UserRole. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('roles')->upsert(
            array_map(fn (UserRole $role) => [
                'key' => $role->value,
                'label' => $role->label(),
                'created_at' => $now,
                'updated_at' => $now,
            ], UserRole::cases()),
            uniqueBy: ['key'],
            update: ['label', 'updated_at'],
        );
    }
}
