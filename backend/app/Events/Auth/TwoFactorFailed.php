<?php

declare(strict_types=1);

namespace App\Events\Auth;

use Illuminate\Foundation\Events\Dispatchable;

/** Phase 16b: a second factor was refused. The code itself is never logged. */
final class TwoFactorFailed implements SecurityEvent
{
    use Dispatchable;

    public const INVALID_CODE = 'invalid_code';

    public const INVALID_RECOVERY_CODE = 'invalid_recovery_code';

    /** The account's second factor is locked (TwoFactorAuthentication::MAX_FAILURES). */
    public const TOO_MANY_FAILURES = 'too_many_failures';

    public function __construct(public readonly int $userId, public readonly string $reason, public readonly ?string $ip) {}

    public function name(): string
    {
        return 'auth.two_factor.failed';
    }

    public function context(): array
    {
        return ['user_id' => $this->userId, 'reason' => $this->reason, 'ip' => $this->ip];
    }
}
