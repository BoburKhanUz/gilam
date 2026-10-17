<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Events\Auth\TwoFactorDisabled;
use App\Events\Auth\TwoFactorEnabled;
use App\Events\Auth\TwoFactorFailed;
use App\Events\Auth\TwoFactorRecoveryCodesRegenerated;
use App\Events\Auth\TwoFactorRecoveryCodeUsed;
use App\Models\User;
use App\Support\Auth\RecoveryCodes;
use App\Support\Auth\Totp;
use App\Support\Operations\OperationsAlerts;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * TOTP two-factor authentication of Super Admins (Phase 16b, decision Q10;
 * docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md §2): setting it up, codes
 * that work once each, single-use recovery codes, and a per-account lock
 * after repeated wrong codes (which also sends a Telegram warning: someone
 * else knows the password).
 */
final class TwoFactorAuthentication
{
    public const TOTP = 'totp';

    public const RECOVERY_CODE = 'recovery_code';

    /** Wrong second factors per account (any IP, any challenge) before the lock. */
    public const MAX_FAILURES = 5;

    public const FAILURE_WINDOW_SECONDS = 15 * 60;

    public function __construct(private readonly AuditLogger $audit, private readonly OperationsAlerts $alerts) {}

    public static function required(): bool
    {
        return config('platform.auth.super_admin_two_factor') !== 'optional';
    }

    /** @return array{enabled: bool, confirmed_at: string|null, recovery_codes_left: int, required: bool} */
    public function status(User $user): array
    {
        return [
            'enabled' => $user->hasTwoFactorEnabled(),
            'confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
            'recovery_codes_left' => $user->hasTwoFactorEnabled() ? $this->recoveryCodesLeft($user) : 0,
            'required' => self::required(),
        ];
    }

    /**
     * A new secret waiting for its first code (it replaces an earlier one
     * that was never confirmed).
     *
     * @return array{secret: string, otpauth_url: string}
     */
    public function begin(User $user): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw TwoFactorRefused::alreadyEnabled();
        }

        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_last_used_step' => null])->save();

        return [
            'secret' => $secret,
            'otpauth_url' => Totp::uri($secret, (string) ($user->email ?? $user->phone), (string) config('platform.auth.two_factor_issuer')),
        ];
    }

    /**
     * Turns two-factor on with the first code: every other session ends and
     * the recovery codes are returned — the only time they are shown.
     *
     * @return list<string>
     */
    public function confirm(User $user, string $code, ?int $keepTokenId, ?string $ip): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw TwoFactorRefused::alreadyEnabled();
        }
        if ($user->two_factor_secret === null) {
            throw TwoFactorRefused::notPending();
        }
        if (! $this->acceptTotp($user, $code)) {
            throw self::invalid('code');
        }

        [$codes, $revoked] = DB::transaction(function () use ($user, $keepTokenId) {
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            $codes = $this->replaceRecoveryCodes($user);
            $revoked = $this->endSessions($user, $keepTokenId);
            $this->audit->record($user, AuditAction::ADMIN_TWO_FACTOR_ENABLED, $user);

            return [$codes, $revoked];
        });

        TwoFactorEnabled::dispatch($user, $revoked, $ip);

        return $codes;
    }

    /**
     * Checks a second factor — a TOTP code or a recovery code — and spends it.
     * Returns which one was accepted, or null (counted toward the lock).
     *
     * @throws ThrottleRequestsException while the account's second factor is locked
     */
    public function accept(User $user, ?string $code, ?string $recoveryCode, ?string $ip): ?string
    {
        $this->assertNotLocked($user, $ip);

        if ($code !== null && $code !== '') {
            $method = $this->acceptTotp($user, $code) ? self::TOTP : null;
        } elseif ($recoveryCode !== null && $recoveryCode !== '') {
            $method = $this->acceptRecoveryCode($user, $recoveryCode) ? self::RECOVERY_CODE : null;
        } else {
            $method = null;
        }

        if ($method === null) {
            $this->failed($user, $recoveryCode !== null && $recoveryCode !== '' && ($code === null || $code === '')
                ? TwoFactorFailed::INVALID_RECOVERY_CODE : TwoFactorFailed::INVALID_CODE, $ip);

            return null;
        }

        RateLimiter::clear(self::failuresKey($user));
        if ($method === self::RECOVERY_CODE) {
            TwoFactorRecoveryCodeUsed::dispatch($user, $this->recoveryCodesLeft($user), $ip);
        }

        return $method;
    }

    /** @throws ThrottleRequestsException while the account's second factor is locked */
    public function assertNotLocked(User $user, ?string $ip): void
    {
        $key = self::failuresKey($user);

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES)) {
            TwoFactorFailed::dispatch($user->getKey(), TwoFactorFailed::TOO_MANY_FAILURES, $ip);

            throw new ThrottleRequestsException('Too many wrong codes.', null, ['Retry-After' => RateLimiter::availableIn($key)]);
        }
    }

    /**
     * New recovery codes (the old ones stop working), with a current code:
     * a stolen session alone cannot mint lasting access.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user, string $code, ?string $ip): array
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw TwoFactorRefused::notEnabled();
        }
        if ($this->accept($user, $code, null, $ip) === null) {
            throw self::invalid('code');
        }

        $codes = DB::transaction(function () use ($user) {
            $codes = $this->replaceRecoveryCodes($user);
            $this->audit->record($user, AuditAction::ADMIN_RECOVERY_CODES_REGENERATED, $user);

            return $codes;
        });

        TwoFactorRecoveryCodesRegenerated::dispatch($user, $ip);

        return $codes;
    }

    /** Turned off by the account itself, with a code or a recovery code; other sessions end. */
    public function disable(User $user, ?string $code, ?string $recoveryCode, ?int $keepTokenId, ?string $ip): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw TwoFactorRefused::notEnabled();
        }
        if ($this->accept($user, $code, $recoveryCode, $ip) === null) {
            throw self::invalid($code !== null && $code !== '' ? 'code' : 'recovery_code');
        }

        $revoked = $this->turnOff($user, $keepTokenId, 'self');
        TwoFactorDisabled::dispatch($user, 'self', $revoked, $ip);
    }

    /**
     * Break-glass on the server (`auth:two-factor:disable`) for a lost device
     * and no recovery code left: off, and every session ends.
     */
    public function disableFromConsole(User $user): int
    {
        $revoked = $this->turnOff($user, null, 'console');
        TwoFactorDisabled::dispatch($user, 'console', $revoked, null);

        return $revoked;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return $user->twoFactorRecoveryCodes()->whereNull('used_at')->count();
    }

    public static function failuresKey(User $user): string
    {
        return 'two-factor-failures:'.$user->getKey();
    }

    public static function invalid(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => $field === 'recovery_code' ? 'The recovery code is not valid.' : 'The code is not valid.']);
    }

    /** The step is recorded with a conditional update, so one code never works twice — not even in two parallel requests. */
    private function acceptTotp(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;
        $step = $secret === null ? null : Totp::verify($secret, trim($code), now()->getTimestamp(), $user->two_factor_last_used_step);
        if ($step === null) {
            return false;
        }

        $accepted = User::query()->whereKey($user->getKey())
            ->where(fn ($q) => $q->whereNull('two_factor_last_used_step')->orWhere('two_factor_last_used_step', '<', $step))
            ->update(['two_factor_last_used_step' => $step]);
        if ($accepted === 1) {
            $user->forceFill(['two_factor_last_used_step' => $step])->syncOriginalAttribute('two_factor_last_used_step');
        }

        return $accepted === 1;
    }

    private function acceptRecoveryCode(User $user, string $code): bool
    {
        return $user->twoFactorRecoveryCodes()
            ->whereNull('used_at')
            ->where('code_hash', RecoveryCodes::hash($code))
            ->update(['used_at' => now()]) === 1;
    }

    private function failed(User $user, string $reason, ?string $ip): void
    {
        $key = self::failuresKey($user);
        RateLimiter::hit($key, self::FAILURE_WINDOW_SECONDS);
        TwoFactorFailed::dispatch($user->getKey(), $reason, $ip);

        if (RateLimiter::attempts($key) === self::MAX_FAILURES) {
            $this->alerts->warning('two-factor-lock:'.$user->getKey(), "Super Admin #{$user->getKey()}: ".self::MAX_FAILURES
                .' wrong two-factor codes within 15 minutes — someone may know the password. The second factor is locked for 15 minutes.');
        }
    }

    /** @return list<string> */
    private function replaceRecoveryCodes(User $user): array
    {
        $codes = RecoveryCodes::generate();
        $user->twoFactorRecoveryCodes()->delete();
        $user->twoFactorRecoveryCodes()->createMany(array_map(fn (string $c) => ['code_hash' => RecoveryCodes::hash($c)], $codes));

        return $codes;
    }

    private function turnOff(User $user, ?int $keepTokenId, string $via): int
    {
        return DB::transaction(function () use ($user, $keepTokenId, $via) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_used_step' => null])->save();
            $user->twoFactorRecoveryCodes()->delete();
            $revoked = $this->endSessions($user, $keepTokenId);
            $this->audit->record($via === 'console' ? null : $user, AuditAction::ADMIN_TWO_FACTOR_DISABLED, $user, ['via' => $via]);

            return $revoked;
        });
    }

    private function endSessions(User $user, ?int $keepTokenId): int
    {
        return $user->tokens()->when($keepTokenId !== null, fn ($query) => $query->whereKeyNot($keepTokenId))->delete();
    }
}
