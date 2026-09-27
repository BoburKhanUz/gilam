<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

final class PasswordChanged implements SecurityEvent
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly int $revokedTokens, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.password.changed';
    }

    public function context(): array
    {
        return ['user_id' => $this->user->getKey(), 'revoked_tokens' => $this->revokedTokens, 'ip' => $this->ip];
    }
}
