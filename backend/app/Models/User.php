<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

/**
 * Identity and authentication only. Factory membership, customer profiles and
 * employee profiles are separate domain models (Phase 3+), related to users.
 *
 * @property string|null $password null: no password sign-in (Telegram sign-in)
 * @property UserRole $role
 * @property UserStatus $status
 * @property string|null $two_factor_secret
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_used_step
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
        'two_factor_secret',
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
            // Phase 16b: the TOTP secret is encrypted with APP_KEY.
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_step' => 'integer',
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

    /** Two-factor authentication is set up and confirmed (Super Admins, Phase 16b). */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->hasTwoFactorSecret();
    }

    /**
     * A two-factor key is stored (confirmed or not). Checked on the stored
     * value without decrypting it, so it also answers when the key cannot
     * be read (an APP_KEY change without APP_PREVIOUS_KEYS).
     */
    public function hasTwoFactorSecret(): bool
    {
        return ($this->getAttributes()['two_factor_secret'] ?? null) !== null;
    }

    /** @return HasMany<TwoFactorRecoveryCode, $this> */
    public function twoFactorRecoveryCodes(): HasMany
    {
        return $this->hasMany(TwoFactorRecoveryCode::class);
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
