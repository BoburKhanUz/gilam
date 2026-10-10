<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            // Starter catalogue; never overwrites the Super Admin's edits.
            ServiceCategorySeeder::class,
        ]);

        if (filled(config('platform.super_admin.email'))) {
            $this->call(SuperAdminSeeder::class);
        } else {
            $this->command?->warn('SUPER_ADMIN_EMAIL is not set; skipping Super Admin provisioning.');
        }
    }
}
