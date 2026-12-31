<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Push\PushMessage;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;

/**
 * Renders a stored notification (type + parameters) into push text in one
 * language (D7). The in-app lists are rendered by the apps from the same
 * type + parameters.
 */
final class NotificationRenderer
{
    public const LOCALES = ['uz', 'ru'];

    public const DEFAULT_LOCALE = 'uz';

    public function render(UserNotification $notification, string $locale): PushMessage
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : self::DEFAULT_LOCALE;
        $data = $notification->data;
        $replace = [
            'factory' => (string) ($data['factory_name'] ?? ''),
            'district' => (string) ($data["district_{$locale}"] ?? ''),
            'order' => (string) ($data['order_number'] ?? ''),
            'amount' => $this->money($data['final_total'] ?? $data['amount'] ?? null, $locale),
            'date' => $this->date($data['ends_at'] ?? $data['period_ends_at'] ?? null),
        ];
        $key = "notifications.{$notification->type}";

        return new PushMessage(
            title: __("{$key}.title", $replace, $locale),
            body: __("{$key}.body", $replace, $locale),
            data: array_filter([
                'notification_id' => (string) $notification->id,
                'type' => (string) $notification->type,
                'order_id' => isset($data['order_id']) ? (string) $data['order_id'] : null,
            ], fn ($v) => $v !== null),
        );
    }

    /** Whole soʻm with thin grouping: 130 040 soʻm. */
    public function money(int|string|null $amount, string $locale): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        return number_format((int) $amount, 0, '', "\u{00A0}")."\u{00A0}".__('notifications.currency', [], $locale);
    }

    /** dd.mm.yyyy in the business timezone. */
    public function date(?string $iso): string
    {
        return $iso === null ? '' : CarbonImmutable::parse($iso)->setTimezone(config('platform.business_timezone'))->format('d.m.Y');
    }
}
