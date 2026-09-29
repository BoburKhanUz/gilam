<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

/**
 * Identity and authentication only. Factory membership, customer profiles and
 * employee profiles are separate domain models (Phase 3+), related to users.
 *
 * @property UserRole $role
 * @property UserStatus $status
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Deliberately excludes role and status: privileged attributes are only
     * ever set explicitly (forceFill) by server-side provisioning code.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'phone',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SUPER_ADMIN;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::ACTIVE;
    }

    /** Customers only. @return HasOne<CustomerProfile, $this> */
    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    /** Factory owners only: the (non-deleted) factory they own. @return HasOne<Factory, $this> */
    public function ownedFactory(): HasOne
    {
        return $this->hasOne(Factory::class, 'owner_id');
    }

    /** Employees only: their current (non-deleted) employment. @return HasOne<Employee, $this> */
    public function employment(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /** One token per device/session, with an explicit expiry the client can see. */
    public function issueAccessToken(string $deviceName): NewAccessToken
    {
        $ttl = $this->isSuperAdmin()
            ? config('platform.auth.admin_token_ttl_minutes')
            : config('platform.auth.token_ttl_minutes');

        return $this->createToken($deviceName, ['*'], now()->addMinutes((int) $ttl));
    }
}
