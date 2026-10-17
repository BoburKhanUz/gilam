<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Phase 16b: a recovery code signed in (or turned two-factor off); it cannot be used again. */
final class TwoFactorRecoveryCodeUsed implements SecurityEvent
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly int $left, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.two_factor.recovery_code_used';
    }

    public function context(): array
    {
        return ['user_id' => $this->user->getKey(), 'recovery_codes_left' => $this->left, 'ip' => $this->ip];
    }
}
