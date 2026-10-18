<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Events\Auth\UserLoggedIn;
use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

/** The second step of a Super Admin sign-in (Phase 16b): the challenge plus a code or a recovery code → a token. */
final class CompleteTwoFactorLogin
{
    public function __construct(private readonly TwoFactorChallenges $challenges, private readonly TwoFactorAuthentication $twoFactor) {}

    /**
     * @return array{user: User, token: NewAccessToken}
     *
     * @throws TwoFactorRefused 401 for an unknown, expired or exhausted challenge, or a changed account
     * @throws ValidationException 422 for a wrong code (attempts remain)
     * @throws ThrottleRequestsException 429 while the account's second factor is locked
     */
    public function handle(string $challenge, ?string $code, ?string $recoveryCode, ?string $ip): array
    {
        $pending = $this->challenges->find($challenge);
        $user = $pending === null ? null : User::query()->find($pending['user_id']);

        // The account as it was at the password step: still active, still on, same password.
        if ($user === null || ! $user->isActive() || ! $user->hasTwoFactorEnabled() || ! TwoFactorChallenges::passwordUnchanged($pending, $user)) {
            $this->challenges->forget($challenge);

            throw TwoFactorRefused::challengeInvalid();
        }

        if ($this->twoFactor->accept($user, $code, $recoveryCode, $ip) === null) {
            $this->challenges->failed($challenge);

            throw TwoFactorAuthentication::invalid($code !== null && $code !== '' ? 'code' : 'recovery_code');
        }

        $this->challenges->forget($challenge);
        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->issueAccessToken($pending['device_name']);

        UserLoggedIn::dispatch($user, $token->accessToken->getKey(), $pending['device_name'], $ip);

        return ['user' => $user, 'token' => $token];
    }
}
