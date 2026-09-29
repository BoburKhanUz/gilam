<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A factory's effective subscription state, derived from its latest
 * subscription row and the clock (SUBSCRIPTION_SAAS.md §7). `none`: the
 * factory never had a subscription.
 */
enum SubscriptionState: string
{
    case TRIALING = 'trialing';
    case ACTIVE = 'active';
    case PAST_DUE = 'past_due';
    case EXPIRED = 'expired';
    case CANCELLED = 'cancelled';
    case NONE = 'none';

    /** Read-only: every read works, every organization write is refused (decision D3). */
    public function isReadOnly(): bool
    {
        return in_array($this, [self::EXPIRED, self::CANCELLED, self::NONE], true);
    }
}
