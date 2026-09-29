<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/** Sends nothing (default outside production: tests, CI, local stacks without Firebase). */
final class NullPushSender implements PushSender
{
    public function send(string $token, PushMessage $message): PushOutcome
    {
        return PushOutcome::SENT;
    }
}
