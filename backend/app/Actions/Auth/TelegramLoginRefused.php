<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A refused Telegram sign-in with a stable `code` the app can explain (docs/architecture/TELEGRAM_LOGIN.md §4). */
final class TelegramLoginRefused extends HttpException
{
    public const UNAVAILABLE = 'telegram_login_unavailable';

    public const EXPIRED = 'telegram_login_expired';

    /** The phone signs in to the organization app / the admin panel, never here. */
    public const STAFF_ACCOUNT = 'staff_account';

    public const ADMIN_ACCOUNT = 'admin_account';

    private function __construct(int $status, string $message, public readonly string $rule)
    {
        parent::__construct($status, $message);
    }

    public static function unavailable(): self
    {
        return new self(503, 'Signing in with Telegram is not available.', self::UNAVAILABLE);
    }

    public static function expired(): self
    {
        return new self(401, 'The sign-in has expired; start again.', self::EXPIRED);
    }

    public static function notACustomer(bool $admin): self
    {
        return new self(403, 'This account does not belong to the customer app.', $admin ? self::ADMIN_ACCOUNT : self::STAFF_ACCOUNT);
    }
}
