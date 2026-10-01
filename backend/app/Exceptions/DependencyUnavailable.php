<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An infrastructure dependency the request cannot do without is unreachable
 * (Phase 15, QF1 / QF6). Rendered as 503 with a stable `code` and a
 * Retry-After; the message never names a host, a connection or a path.
 * Nothing was saved when this is thrown.
 */
final class DependencyUnavailable extends RuntimeException
{
    public const STORAGE = 'storage_unavailable';

    public const SERVICE = 'service_unavailable';

    public const RETRY_AFTER_SECONDS = 30;

    private function __construct(string $message, public readonly string $rule, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function storage(?Throwable $previous = null): self
    {
        return new self('File storage is temporarily unavailable. Nothing was saved; please try again shortly.', self::STORAGE, $previous);
    }

    public static function service(?Throwable $previous = null): self
    {
        return new self('The service is temporarily unavailable. Please try again shortly.', self::SERVICE, $previous);
    }
}
