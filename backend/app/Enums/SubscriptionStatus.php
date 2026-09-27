<?php

declare(strict_types=1);

namespace App\Enums;

enum SubscriptionStatus: string
{
    case TRIALING = 'trialing';
    case ACTIVE = 'active';
    case PAST_DUE = 'past_due';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';

    /**
     * Statuses of the (at most one) current subscription of a factory —
     * must match the subscriptions_one_live_per_factory index.
     *
     * @return list<string>
     */
    public static function live(): array
    {
        return [self::TRIALING->value, self::ACTIVE->value, self::PAST_DUE->value];
    }
}
