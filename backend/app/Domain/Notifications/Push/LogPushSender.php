<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use Illuminate\Support\Facades\Log;

/**
 * Records that a push would have been sent (local Docker, live checks). Logs
 * identifiers only — never the token or the text (PHASE_13 §19).
 */
final class LogPushSender implements PushSender
{
    public function send(string $token, PushMessage $message): PushOutcome
    {
        Log::info('push.sent', [
            'driver' => 'log',
            'notification_id' => $message->data['notification_id'] ?? null,
            'type' => $message->data['type'] ?? null,
            'device' => self::fingerprint($token),
        ]);

        return PushOutcome::SENT;
    }

    /** A short, non-reversible label for a token in logs. */
    public static function fingerprint(string $token): string
    {
        return substr(hash('sha256', $token), 0, 12);
    }
}
