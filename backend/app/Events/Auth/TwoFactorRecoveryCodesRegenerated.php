<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Phase 16b: new recovery codes replaced the old ones (all old codes stopped working). */
final class TwoFactorRecoveryCodesRegenerated implements SecurityEvent
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.two_factor.recovery_codes_regenerated';
    }

    public function context(): array
    {
        return ['user_id' => $this->user->getKey(), 'ip' => $this->ip];
    }
}
