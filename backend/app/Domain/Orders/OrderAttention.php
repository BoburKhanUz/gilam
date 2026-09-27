<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Orders that need a factory employee's attention (Phase 9, G2/G3). One
 * definition per category, used by both the summary counts and the list
 * filter (docs/architecture/ORGANIZATION_MOBILE_APP.md §3).
 */
final class OrderAttention
{
    public const CATEGORIES = [
        'needs_acceptance',
        'needs_measurement',
        'awaiting_customer_confirmation',
        'ready_to_wash',
        'ready_for_delivery',
        'ready_for_collection',
        'outstanding_balance',
    ];

    public static function apply(Builder $query, string $category): Builder
    {
        return match ($category) {
            // A new order waits for accept / reject.
            'needs_acceptance' => $query->where('status', OrderStatus::PENDING->value),
            // Carpets are at the factory and not finally priced yet.
            'needs_measurement' => $query->where(fn (Builder $q) => $q
                ->where('status', OrderStatus::RECEIVED->value)
                ->orWhere(fn (Builder $q) => $q->where('status', OrderStatus::MEASURING->value)->whereNull('final_total'))),
            // Priced, waiting for the customer (or staff on their behalf) to confirm.
            'awaiting_customer_confirmation' => $query->where('status', OrderStatus::MEASURING->value)
                ->whereNotNull('final_total')->whereNull('final_confirmed_at'),
            // Confirmed: washing can start.
            'ready_to_wash' => $query->where('status', OrderStatus::MEASURING->value)
                ->whereNotNull('final_total')->whereNotNull('final_confirmed_at'),
            'ready_for_delivery' => $query->where('status', OrderStatus::READY->value)->where('delivery_required', true),
            'ready_for_collection' => $query->where('status', OrderStatus::READY->value)->where('delivery_required', false),
            // Money due now: ready, on its way or completed, with a remainder.
            'outstanding_balance' => $query->whereIn('status', [OrderStatus::READY->value, OrderStatus::DELIVERING->value, OrderStatus::COMPLETED->value])
                ->where('remaining_amount', '>', 0),
            default => throw new InvalidArgumentException("Unknown attention category {$category}."),
        };
    }
}
