<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Events\Auth\LoginFailed;
use App\Events\Auth\UserLoggedIn;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AuthenticateUser
{
    private static ?string $dummyHash = null;

    /**
     * @return array{user: User, token: NewAccessToken}
     *
     * @throws HttpException 401 on bad credentials, 403 for a suspended account
     */
    public function handle(string $login, string $password, string $deviceName, ?string $ip): array
    {
        $identifier = PhoneNumber::normalizeLoginIdentifier($login);
        $user = User::where(str_contains($identifier, '@') ? 'email' : 'phone', $identifier)->first();

        // Hash even when the account doesn't exist, so response time doesn't
        // reveal which phone numbers / emails are registered.
        $valid = Hash::check($password, $user?->password ?? (self::$dummyHash ??= Hash::make(Str::random(40))));

        if (! $user || ! $valid) {
            LoginFailed::dispatch(LoginFailed::REASON_INVALID_CREDENTIALS, $this->fingerprint($identifier), $user?->getKey(), $ip);

            throw new HttpException(401, 'Invalid credentials.');
        }

        // Only revealed to someone who already knows the password.
        if (! $user->isActive()) {
            LoginFailed::dispatch(LoginFailed::REASON_ACCOUNT_SUSPENDED, $this->fingerprint($identifier), $user->getKey(), $ip);

            throw new AccessDeniedHttpException('Your account is suspended.');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->issueAccessToken($deviceName);

        UserLoggedIn::dispatch($user, $token->accessToken->getKey(), $deviceName, $ip);

        return ['user' => $user, 'token' => $token];
    }

    private function fingerprint(string $identifier): string
    {
        return substr(hash_hmac('sha256', $identifier, (string) config('app.key')), 0, 32);
    }
}
