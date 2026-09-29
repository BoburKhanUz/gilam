<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Domain\Notifications\NotificationRenderer;
use App\Domain\Notifications\Push\PushFailed;
use App\Domain\Notifications\Push\PushOutcome;
use App\Domain\Notifications\Push\PushSender;
use App\Enums\UserRole;
use App\Models\CustomerProfile;
use App\Models\DeviceToken;
use App\Models\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Delivers one stored notification to one device (PHASE_13 §18). Transient
 * provider failures are retried with backoff; a dead token is removed; a
 * permanent refusal fails the job (visible in failed_jobs). The business
 * action that caused it is never affected.
 */
final class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(
        public readonly string $notificationId,
        public readonly int $deviceTokenId,
    ) {}

    public function handle(PushSender $sender, NotificationRenderer $renderer): void
    {
        $notification = UserNotification::query()->find($this->notificationId);
        $device = DeviceToken::query()->find($this->deviceTokenId);

        // Gone meanwhile, or the token now belongs to someone else (a shared
        // phone signed in to another account): never push to it.
        if ($notification === null || $device === null || $device->user_id !== (int) $notification->notifiable_id) {
            return;
        }

        try {
            $outcome = $sender->send($device->token, $renderer->render($notification, $this->locale($device)));
        } catch (PushFailed $e) {
            $this->fail($e);

            return;
        }

        if ($outcome === PushOutcome::TOKEN_INVALID) {
            $device->delete();
        }
    }

    /** Customers: their profile language (preferred_locale); staff: the language the app registered (D7). */
    private function locale(DeviceToken $device): string
    {
        $user = $device->user;
        if ($user?->role === UserRole::CUSTOMER) {
            return CustomerProfile::query()->where('user_id', $user->id)->value('preferred_locale') ?? $device->locale;
        }

        return $device->locale;
    }
}
