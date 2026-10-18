<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A two-factor refusal with a stable `code` clients can explain (Phase 16b;
 * docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md §2).
 */
final class TwoFactorRefused extends HttpException
{
    public const SETUP_REQUIRED = 'two_factor_setup_required';

    public const ALREADY_ENABLED = 'two_factor_already_enabled';

    public const NOT_ENABLED = 'two_factor_not_enabled';

    public const NOT_PENDING = 'two_factor_not_pending';

    public const CHALLENGE_INVALID = 'two_factor_challenge_invalid';

    private function __construct(int $status, string $message, public readonly string $rule)
    {
        parent::__construct($status, $message);
    }

    public static function setupRequired(): self
    {
        return new self(403, 'Set up two-factor authentication to continue.', self::SETUP_REQUIRED);
    }

    public static function alreadyEnabled(): self
    {
        return new self(409, 'Two-factor authentication is already on; turn it off first.', self::ALREADY_ENABLED);
    }

    public static function notEnabled(): self
    {
        return new self(409, 'Two-factor authentication is not on.', self::NOT_ENABLED);
    }

    public static function notPending(): self
    {
        return new self(409, 'Start the set-up first: there is no key waiting for its first code.', self::NOT_PENDING);
    }

    public static function challengeInvalid(): self
    {
        return new self(401, 'The sign-in has expired; sign in again.', self::CHALLENGE_INVALID);
    }
}
