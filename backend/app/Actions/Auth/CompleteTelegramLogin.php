<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\Auth\LoginFailed;
use App\Events\Auth\PasswordChanged;
use App\Events\Auth\UserLoggedIn;
use App\Events\Auth\UserRegistered;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The code from the Telegram bot → a token (docs/architecture/TELEGRAM_LOGIN.md).
 * Customers only: a phone nobody uses yet gets a new customer account
 * without a password; staff and Super Admins keep their own sign-in.
 */
final class CompleteTelegramLogin
{
    public function __construct(private readonly TelegramLogins $logins) {}

    /**
     * @return array{user: User, token: NewAccessToken}
     *
     * @throws TelegramLoginRefused 401 for an expired sign-in, 403 for a staff or admin account
     * @throws ValidationException 422 for a wrong code
     * @throws AccessDeniedHttpException 403 for a suspended account
     */
    public function handle(string $request, string $code, ?string $ip): array
    {
        $login = $this->logins->redeem($request, $code);

        try {
            [$user, $created, $revoked] = $this->account($login);
        } catch (UniqueConstraintViolationException) {
            // The same new number signed in twice at once: the account exists now.
            [$user, $created, $revoked] = $this->account($login);
        }

        if ($user->role !== UserRole::CUSTOMER) {
            throw TelegramLoginRefused::notACustomer($user->isSuperAdmin());
        }

        if (! $user->isActive()) {
            LoginFailed::dispatch(LoginFailed::REASON_ACCOUNT_SUSPENDED, AuthenticateUser::fingerprintOf($login['phone']), $user->getKey(), $ip);

            throw new AccessDeniedHttpException('Your account is suspended.');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->issueAccessToken($login['device_name']);

        if ($created) {
            UserRegistered::dispatch($user, $ip);
        }
        if ($revoked !== null) {
            PasswordChanged::dispatch($user, $revoked, $ip);
        }
        UserLoggedIn::dispatch($user, $token->accessToken->getKey(), $login['device_name'], $ip);

        return ['user' => $user, 'token' => $token];
    }

    /**
     * @param  array{phone: string, name: string, locale: string, device_name: string}  $login
     * @return array{0: User, 1: bool, 2: int|null} the account, whether it is new, and the
     *                                              sessions ended when its phone was first verified
     */
    private function account(array $login): array
    {
        return DB::transaction(function () use ($login) {
            $user = User::query()->where('phone', $login['phone'])->lockForUpdate()->first();

            if ($user === null) {
                $user = User::make(['name' => $login['name'], 'phone' => $login['phone']])->forceFill([
                    'role' => UserRole::CUSTOMER,
                    'status' => UserStatus::ACTIVE,
                    'phone_verified_at' => now(),
                ]);
                $user->save();
                $user->customerProfile()->create(['preferred_locale' => $login['locale']]);

                return [$user, true, null];
            }

            if ($user->role !== UserRole::CUSTOMER || ! $user->isActive() || $user->phone_verified_at !== null) {
                return [$user, false, null];
            }

            // Registration with a password never proved the number, so anyone
            // could have made this account. Its phone's owner is here now:
            // the old password and sessions end before the phone counts as verified.
            $user->forceFill(['password' => null, 'phone_verified_at' => now()])->save();

            return [$user, false, $user->tokens()->delete()];
        });
    }
}
