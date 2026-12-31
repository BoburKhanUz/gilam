<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\DomainRuleViolation;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The customer rates their completed order, once (BUSINESS_RULES.md §18). */
final class ReviewOrder
{
    public function handle(Order $order, User $customer, int $rating): Order
    {
        // Callers already scope lookups to the customer; this is the domain's own guard.
        if ($order->factoryCustomer?->user_id !== $customer->id) {
            throw new DomainRuleViolation('This is not your order.');
        }

        return DB::transaction(function () use ($order, $rating) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== OrderStatus::COMPLETED) {
                throw new DomainRuleViolation('Only a completed order can be reviewed.');
            }

            if ($locked->review !== null) {
                throw new DomainRuleViolation('This order is already reviewed.', DomainRuleViolation::ORDER_ALREADY_REVIEWED);
            }

            (new Review)->forceFill(['factory_id' => $locked->factory_id, 'order_id' => $locked->id, 'rating' => $rating])->save();

            return $order->refresh();
        });
    }

    public static function customerMayReview(Order $order): bool
    {
        return $order->status === OrderStatus::COMPLETED && $order->review === null;
    }
}
