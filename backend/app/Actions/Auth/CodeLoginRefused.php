<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A refused customer sign-in with a code, from Telegram or by SMS; the stable
 * `code` lets the app explain it (docs/api/v1/auth.md).
 */
final class CodeLoginRefused extends HttpException
{
    public const TELEGRAM_UNAVAILABLE = 'telegram_login_unavailable';

    public const TELEGRAM_EXPIRED = 'telegram_login_expired';

    public const SMS_UNAVAILABLE = 'sms_login_unavailable';

    public const SMS_EXPIRED = 'sms_login_expired';

    /** The phone signs in to the organization app / the admin panel, never here. */
    public const STAFF_ACCOUNT = 'staff_account';

    public const ADMIN_ACCOUNT = 'admin_account';

    private function __construct(int $status, string $message, public readonly string $rule)
    {
        parent::__construct($status, $message);
    }

    public static function telegramUnavailable(): self
    {
        return new self(503, 'Signing in with Telegram is not available.', self::TELEGRAM_UNAVAILABLE);
    }

    public static function telegramExpired(): self
    {
        return new self(401, 'The sign-in has expired; start again.', self::TELEGRAM_EXPIRED);
    }

    public static function smsUnavailable(): self
    {
        return new self(503, 'The code could not be sent by SMS.', self::SMS_UNAVAILABLE);
    }

    public static function smsExpired(): self
    {
        return new self(401, 'The sign-in has expired; ask for a new code.', self::SMS_EXPIRED);
    }

    public static function notACustomer(bool $admin): self
    {
        return new self(403, 'This account does not belong to the customer app.', $admin ? self::ADMIN_ACCOUNT : self::STAFF_ACCOUNT);
    }
}
