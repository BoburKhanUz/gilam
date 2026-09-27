<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * Provisions the initial Super Admin from config('platform.super_admin'),
 * i.e. SUPER_ADMIN_NAME / SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD (decision D7).
 *
 * Idempotent: an existing account with that email is never modified —
 * in particular its password is never reset by re-seeding.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('platform.super_admin');

        $validator = Validator::make($config, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        if ($validator->fails()) {
            // Only field names — never echo the configured values.
            throw new RuntimeException(
                'Super Admin not provisioned: set valid SUPER_ADMIN_NAME, SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD '
                .'(password: 12+ characters with upper and lower case letters, numbers and symbols). Invalid: '
                .implode(', ', $validator->errors()->keys())
            );
        }

        $email = mb_strtolower(trim($config['email']));

        if (User::where('email', $email)->exists()) {
            $this->command?->info('Super Admin already exists; left unchanged.');

            return;
        }

        User::make([
            'name' => $config['name'],
            'email' => $email,
            'password' => $config['password'],
        ])->forceFill([
            'role' => UserRole::SUPER_ADMIN,
            'status' => UserStatus::ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        $this->command?->info('Super Admin provisioned. Remove SUPER_ADMIN_PASSWORD from the environment now.');
    }
}
