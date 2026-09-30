<?php

declare(strict_types=1);

namespace App\Events\Auth;

use Illuminate\Foundation\Events\Dispatchable;

final class LoginFailed implements SecurityEvent
{
    use Dispatchable;

    public const REASON_INVALID_CREDENTIALS = 'invalid_credentials';

    public const REASON_ACCOUNT_SUSPENDED = 'account_suspended';

    /** Phase 14, D4: the account's failed-login limit was reached. */
    public const REASON_TOO_MANY_FAILURES = 'too_many_failures';

    /**
     * @param  string  $identifierFingerprint  keyed HMAC of the normalized login identifier:
     *                                         correlates attempts on one account without logging it
     */
    public function __construct(
        public readonly string $reason,
        public readonly string $identifierFingerprint,
        public readonly ?int $userId,
        public readonly ?string $ip,
    ) {}

    public function name(): string
    {
        return 'auth.login.failed';
    }

    public function context(): array
    {
        return [
            'reason' => $this->reason,
            'identifier_fingerprint' => $this->identifierFingerprint,
            'user_id' => $this->userId,
            'ip' => $this->ip,
        ];
    }
}
