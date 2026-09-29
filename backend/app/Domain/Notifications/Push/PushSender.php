<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/**
 * Sends one push to one device token. Drivers (config push.driver): `fcm`
 * (Firebase HTTP v1), `log`, `null`. A transient failure throws
 * PushTemporarilyFailed (the job retries); a permanent one throws
 * PushFailed; a dead token is reported as TOKEN_INVALID (it is removed).
 */
interface PushSender
{
    public function send(string $token, PushMessage $message): PushOutcome;
}
