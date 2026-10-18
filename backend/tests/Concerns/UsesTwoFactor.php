<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Support\Auth\RecoveryCodes;
use App\Support\Auth\Totp;
use Illuminate\Support\Carbon;

/** Phase 16b: a Super Admin's authenticator app, for tests. */
trait UsesTwoFactor
{
    /** Codes depend on the clock: every test runs 15 s into one 30-second step, frozen. */
    protected function freezeInsideAStep(): void
    {
        $this->travelTo(Carbon::createFromTimestamp(1_800_000_015));
    }

    /**
     * Two-factor on, as POST /auth/two-factor/confirm leaves it.
     *
     * @return list<string> the recovery codes
     */
    protected function enableTwoFactor(User $user): array
    {
        $codes = RecoveryCodes::generate();
        $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now(), 'two_factor_last_used_step' => null])->save();
        $user->twoFactorRecoveryCodes()->createMany(array_map(fn (string $code) => ['code_hash' => RecoveryCodes::hash($code)], $codes));

        return $codes;
    }

    /** What the authenticator app shows now — or $steps 30-second steps away. */
    protected function totp(User $user, int $steps = 0): string
    {
        return Totp::codeAt((string) $user->fresh()?->two_factor_secret, Totp::step(now()->getTimestamp()) + $steps);
    }

    /** Six digits that are not a valid code anywhere in the accepted window. */
    protected function wrongCode(User $user): string
    {
        $valid = [$this->totp($user, -1), $this->totp($user), $this->totp($user, 1)];
        $candidate = 0;
        while (in_array(sprintf('%06d', $candidate), $valid, true)) {
            $candidate++;
        }

        return sprintf('%06d', $candidate);
    }
}
