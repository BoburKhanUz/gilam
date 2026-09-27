<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Idempotently syncs the permissions catalog with App\Enums\Permission. */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('permissions')->upsert(
            array_map(fn (Permission $permission) => [
                'key' => $permission->value,
                'group' => $permission->group(),
                'label' => $permission->label(),
                'owner_only' => $permission->isOwnerOnly(),
                'created_at' => $now,
                'updated_at' => $now,
            ], Permission::cases()),
            uniqueBy: ['key'],
            update: ['group', 'label', 'owner_only', 'updated_at'],
        );
    }
}
