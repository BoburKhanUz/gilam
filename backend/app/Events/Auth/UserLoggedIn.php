<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

final class UserLoggedIn implements SecurityEvent
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly int $tokenId,
        public readonly string $deviceName,
        public readonly ?string $ip,
    ) {}

    public function name(): string
    {
        return 'auth.login.succeeded';
    }

    public function context(): array
    {
        return [
            'user_id' => $this->user->getKey(),
            'token_id' => $this->tokenId,
            'device_name' => $this->deviceName,
            'ip' => $this->ip,
        ];
    }
}
