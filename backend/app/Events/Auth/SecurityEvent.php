<?php

declare(strict_types=1);

namespace App\Events\Auth;

/**
 * Authentication/security events. Logged to the `security` channel today;
 * the domain audit log (later phase) subscribes to the same events.
 * context() must never contain passwords, tokens or other secrets.
 */
interface SecurityEvent
{
    public function name(): string;

    /** @return array<string, scalar|null> */
    public function context(): array;
}
