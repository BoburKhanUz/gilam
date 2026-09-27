<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Order lifecycle. Transition table: docs/business/BUSINESS_RULES.md §10.
 * Conditions that depend on the order (pickup/delivery flags, final pricing)
 * are checked by App\Domain\Orders\ChangeOrderStatus.
 */
enum OrderStatus: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case PICKUP = 'pickup';
    case RECEIVED = 'received';
    case MEASURING = 'measuring';
    case WASHING = 'washing';
    case DRYING = 'drying';
    case READY = 'ready';
    case DELIVERING = 'delivering';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case REJECTED = 'rejected';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDING => [self::ACCEPTED, self::REJECTED, self::CANCELLED],
            self::ACCEPTED => [self::PICKUP, self::RECEIVED, self::CANCELLED],
            self::PICKUP => [self::RECEIVED, self::CANCELLED],
            self::RECEIVED => [self::MEASURING, self::CANCELLED],
            self::MEASURING => [self::WASHING, self::CANCELLED],
            self::WASHING => [self::DRYING],
            self::DRYING => [self::READY],
            self::READY => [self::DELIVERING, self::COMPLETED],
            self::DELIVERING => [self::COMPLETED],
            self::COMPLETED, self::CANCELLED, self::REJECTED => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
