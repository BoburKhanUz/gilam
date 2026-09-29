<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores one notification per recipient and queues its pushes (PHASE_13
 * §18). Idempotent: the unique (recipient, source_key) makes a repeated
 * event — a retried job, a re-run command — create and push nothing twice.
 */
final class NotificationPublisher
{
    /**
     * @param  array<string, scalar|null>  $data  event parameters (no personal data of anyone but the recipient)
     * @param  iterable<User>  $recipients  resolved server-side (RecipientResolver)
     * @return int notifications created
     */
    public function publish(NotificationType $type, array $data, ?int $factoryId, string $sourceKey, iterable $recipients): int
    {
        $created = 0;

        // A recipient listed twice is stored once: the unique (recipient,
        // source_key) index ignores the second row.
        foreach ($recipients as $user) {
            // Time-ordered (microseconds first): the list breaks created_at
            // ties — events in the same second — by id, newest first.
            $id = (string) Str::orderedUuid();
            $now = now();
            $inserted = DB::table('notifications')->insertOrIgnore([
                'id' => $id,
                'type' => $type->value,
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $user->id,
                'factory_id' => $factoryId,
                'source_key' => $sourceKey,
                'data' => json_encode($data, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 0) {
                continue; // already notified for this source
            }
            $created++;

            foreach (DeviceToken::query()->where('user_id', $user->id)->pluck('id') as $deviceId) {
                SendPushNotification::dispatch($id, (int) $deviceId)->afterCommit();
            }
        }

        return $created;
    }
}
