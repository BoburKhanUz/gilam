<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\ServiceKind;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Removes an item (and its attached extras) while the order is not finally
 * priced and not closed; the last cleaning item cannot be removed. The
 * estimate is recalculated through the pricing engine. Audited.
 */
final class RemoveOrderItem
{
    public function handle(OrderItem $item, ?User $by = null): void
    {
        $order = $item->order;

        if ($order->isFinallyPriced() || $order->status->isTerminal()) {
            throw new DomainRuleViolation('Items can only be removed before final pricing, from an open order.');
        }

        if ($item->kind === ServiceKind::MAIN
            && $order->items()->where('kind', ServiceKind::MAIN->value)->whereKeyNot($item->id)->doesntExist()) {
            throw new DomainRuleViolation('An order needs at least one cleaning item; cancel the order instead.');
        }

        DB::transaction(function () use ($item, $order, $by) {
            $snapshot = ['order_item_id' => $item->id, 'service_name' => $item->service_name, 'estimated_amount' => $item->estimated_amount];
            $item->delete(); // attached extras go with it (parent_item_id cascades)

            (new RecalculateOrderTotals)->estimated($order);

            app(AuditLogger::class)->record($by, AuditAction::ORDER_ITEM_REMOVED, $order, $snapshot, factoryId: $order->factory_id);
        });
    }
}
