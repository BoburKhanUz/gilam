<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The step between a correct password and the second factor (Phase 16b): a
 * random 64-character challenge, valid 5 minutes for 5 attempts. Only its
 * SHA-256 hash is stored, so the cache never holds a usable value; a
 * password change in between ends it.
 */
final class TwoFactorChallenges
{
    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    /** @return array{challenge: string, expires_at: string} */
    public function issue(User $user, string $deviceName): array
    {
        $challenge = Str::random(64);
        $expiresAt = now()->addSeconds(self::TTL_SECONDS);
        Cache::put(self::key($challenge), [
            'user_id' => $user->getKey(),
            'device_name' => $deviceName,
            'password' => self::passwordFingerprint($user),
        ], $expiresAt);

        return ['challenge' => $challenge, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /** @return array{user_id: int, device_name: string, password: string}|null */
    public function find(string $challenge): ?array
    {
        $pending = Cache::get(self::key($challenge));

        return is_array($pending) ? $pending : null;
    }

    /** @param  array{password?: string}  $pending */
    public static function passwordUnchanged(array $pending, User $user): bool
    {
        return hash_equals((string) ($pending['password'] ?? ''), self::passwordFingerprint($user));
    }

    /** A wrong code: the challenge ends after MAX_ATTEMPTS. */
    public function failed(string $challenge): void
    {
        if (RateLimiter::hit(self::key($challenge).':attempts', self::TTL_SECONDS) >= self::MAX_ATTEMPTS) {
            $this->forget($challenge);
        }
    }

    public function forget(string $challenge): void
    {
        Cache::forget(self::key($challenge));
        RateLimiter::clear(self::key($challenge).':attempts');
    }

    private static function key(string $challenge): string
    {
        return 'two-factor-challenge:'.hash('sha256', $challenge);
    }

    private static function passwordFingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
