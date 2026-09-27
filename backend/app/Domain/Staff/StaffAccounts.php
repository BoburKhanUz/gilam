<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use App\Domain\Audit\AuditLogger;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

/**
 * Accounts of platform staff (factory owners and employees): created only by
 * the Super Admin (owners) or the factory owner (employees), never by
 * themselves. The role is fixed here, never taken from input.
 */
final class StaffAccounts
{
    /** @param array{first_name: string, last_name: string, phone: string, email?: ?string, password: string} $data */
    public function create(UserRole $role, array $data): User
    {
        $user = new User([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'name' => self::fullName($data['first_name'], $data['last_name']),
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'password' => $data['password'],
        ]);
        $user->forceFill(['role' => $role, 'status' => UserStatus::ACTIVE])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data  any of first_name, last_name, phone, email
     * @return array<string, mixed> audit changes
     */
    public function updateIdentity(User $user, array $data): array
    {
        $user->fill(array_intersect_key($data, array_flip(['first_name', 'last_name', 'phone', 'email'])));

        if ($user->isDirty(['first_name', 'last_name'])) {
            $user->name = self::fullName((string) $user->first_name, (string) $user->last_name);
        }

        $changes = AuditLogger::changes($user);
        $user->save();

        return $changes;
    }

    /** Sets a new password and signs the account out everywhere. */
    public function resetPassword(User $user, string $password): void
    {
        $user->forceFill(['password' => $password])->save();
        $this->revokeTokens($user);
    }

    /** Blocks login and ends every session immediately. */
    public function suspend(User $user): void
    {
        $user->forceFill(['status' => UserStatus::SUSPENDED])->save();
        $this->revokeTokens($user);
    }

    public function reactivate(User $user): void
    {
        $user->forceFill(['status' => UserStatus::ACTIVE])->save();
    }

    public function revokeTokens(User $user): int
    {
        return $user->tokens()->delete();
    }

    public static function fullName(string $first, string $last): string
    {
        return trim(trim($first).' '.trim($last));
    }
}
