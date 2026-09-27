<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

final class UserRegistered implements SecurityEvent
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.registered';
    }

    public function context(): array
    {
        return ['user_id' => $this->user->getKey(), 'role' => $this->user->role->value, 'ip' => $this->ip];
    }
}
