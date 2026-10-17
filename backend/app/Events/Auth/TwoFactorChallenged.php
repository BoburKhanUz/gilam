<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Phase 16b: the password was right; the sign-in waits for the second factor (no token yet). */
final class TwoFactorChallenged implements SecurityEvent
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.two_factor.challenged';
    }

    public function context(): array
    {
        return ['user_id' => $this->user->getKey(), 'ip' => $this->ip];
    }
}
