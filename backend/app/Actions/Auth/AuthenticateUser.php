<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Events\Auth\LoginFailed;
use App\Events\Auth\TwoFactorChallenged;
use App\Events\Auth\UserLoggedIn;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AuthenticateUser
{
    /**
     * Per-account failed-login limit (Phase 14, D4), in addition to the
     * route's per-IP limits: after this many wrong passwords for one login
     * identifier within the window, every attempt is refused (429 with
     * Retry-After) without checking the password — from any IP.
     */
    public const MAX_FAILURES = 10;

    public const FAILURE_WINDOW_SECONDS = 15 * 60;

    private static ?string $dummyHash = null;

    public function __construct(private readonly TwoFactorAuthentication $twoFactor, private readonly TwoFactorChallenges $challenges) {}

    /**
     * A token — or, for an account with two-factor authentication on
     * (Phase 16b), a challenge for the second factor and no token.
     *
     * @return array{user: User, token: NewAccessToken|null, challenge: array{challenge: string, expires_at: string}|null}
     *
     * @throws HttpException 401 on bad credentials, 403 for a suspended account, 429 after too many failures
     */
    public function handle(string $login, string $password, string $deviceName, ?string $ip): array
    {
        $identifier = PhoneNumber::normalizeLoginIdentifier($login);
        $failures = 'login-failures:'.$this->fingerprint($identifier);

        if (RateLimiter::tooManyAttempts($failures, self::MAX_FAILURES)) {
            $retryAfter = RateLimiter::availableIn($failures);
            LoginFailed::dispatch(LoginFailed::REASON_TOO_MANY_FAILURES, $this->fingerprint($identifier), null, $ip);
            throw new ThrottleRequestsException('Too many failed login attempts.', null, ['Retry-After' => $retryAfter]);
        }

        $user = User::where(str_contains($identifier, '@') ? 'email' : 'phone', $identifier)->first();

        // Hash even when the account doesn't exist, so response time doesn't
        // reveal which phone numbers / emails are registered.
        $valid = Hash::check($password, $user?->password ?? (self::$dummyHash ??= Hash::make(Str::random(40))));

        if (! $user || ! $valid) {
            RateLimiter::hit($failures, self::FAILURE_WINDOW_SECONDS);
            LoginFailed::dispatch(LoginFailed::REASON_INVALID_CREDENTIALS, $this->fingerprint($identifier), $user?->getKey(), $ip);

            throw new HttpException(401, 'Invalid credentials.');
        }

        // Only revealed to someone who already knows the password.
        if (! $user->isActive()) {
            LoginFailed::dispatch(LoginFailed::REASON_ACCOUNT_SUSPENDED, $this->fingerprint($identifier), $user->getKey(), $ip);

            throw new AccessDeniedHttpException('Your account is suspended.');
        }

        RateLimiter::clear($failures);

        // The password alone never yields a token when two-factor is on.
        if ($user->hasTwoFactorEnabled()) {
            $this->twoFactor->assertNotLocked($user, $ip);
            $challenge = $this->challenges->issue($user, $deviceName);
            TwoFactorChallenged::dispatch($user, $ip);

            return ['user' => $user, 'token' => null, 'challenge' => $challenge];
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->issueAccessToken($deviceName);

        UserLoggedIn::dispatch($user, $token->accessToken->getKey(), $deviceName, $ip);

        return ['user' => $user, 'token' => $token, 'challenge' => null];
    }

    /** The failed-login lock of a phone or e-mail; a password reset by support lifts it. */
    public static function failuresKey(string $login): string
    {
        return 'login-failures:'.self::fingerprintOf(PhoneNumber::normalizeLoginIdentifier($login));
    }

    private function fingerprint(string $identifier): string
    {
        return self::fingerprintOf($identifier);
    }

    /** Correlates attempts on one phone or e-mail in the security log without naming it. */
    public static function fingerprintOf(string $identifier): string
    {
        return substr(hash_hmac('sha256', $identifier, (string) config('app.key')), 0, 32);
    }
}
