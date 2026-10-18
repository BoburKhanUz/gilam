<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Phase 16b: two-factor authentication was turned off, by the account itself (`self`) or on the server (`console`). */
final class TwoFactorDisabled implements SecurityEvent
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly string $via, public readonly int $revokedTokens, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.two_factor.disabled';
    }

    public function context(): array
    {
        return ['user_id' => $this->user->getKey(), 'via' => $this->via, 'revoked_tokens' => $this->revokedTokens, 'ip' => $this->ip];
    }
}
