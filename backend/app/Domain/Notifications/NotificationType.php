<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * The approved event → notification matrix (PHASE_13 §18, D4–D6). Each type
 * has one audience; nothing else is ever sent.
 */
enum NotificationType: string
{
    // To the factory (owner + active employees with orders.view).
    case ORDER_NEW = 'order.new';
    case ORDER_PRICE_CONFIRMED = 'order.price_confirmed';
    case ORDER_PRICE_DECLINED = 'order.price_declined';
    case ORDER_CANCELLED_BY_CUSTOMER = 'order.cancelled_by_customer';

    // To the order's customer (app account).
    case ORDER_ACCEPTED = 'order.accepted';
    case ORDER_REJECTED = 'order.rejected';
    case ORDER_PICKUP = 'order.pickup';
    case ORDER_RECEIVED = 'order.received';
    case ORDER_FINAL_PRICED = 'order.final_priced';
    case ORDER_WASHING = 'order.washing';
    case ORDER_DRYING = 'order.drying';
    case ORDER_READY = 'order.ready';
    case ORDER_DELIVERING = 'order.delivering';
    case ORDER_COMPLETED = 'order.completed';
    case ORDER_CANCELLED = 'order.cancelled';
    case PAYMENT_RECEIVED = 'payment.received';

    // To the customers who asked to be told (DistrictWaitlist).
    case DISTRICT_OPENED = 'district.opened';

    // To the factory owner.
    case SUBSCRIPTION_EXPIRING = 'subscription.expiring';
    case SUBSCRIPTION_EXPIRED = 'subscription.expired';
    case SUBSCRIPTION_PAYMENT_RECORDED = 'subscription.payment_recorded';

    public function audience(): Audience
    {
        return match ($this) {
            self::ORDER_NEW, self::ORDER_PRICE_CONFIRMED, self::ORDER_PRICE_DECLINED, self::ORDER_CANCELLED_BY_CUSTOMER => Audience::FACTORY_STAFF,
            self::SUBSCRIPTION_EXPIRING, self::SUBSCRIPTION_EXPIRED, self::SUBSCRIPTION_PAYMENT_RECORDED => Audience::FACTORY_OWNER,
            default => Audience::CUSTOMER,
        };
    }
}
