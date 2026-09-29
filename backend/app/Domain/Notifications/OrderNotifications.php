<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;

/**
 * Order events → notifications, exactly the approved matrix (PHASE_13 §18,
 * D4, D5). Customer notifications carry only their own order's data;
 * factory notifications only the order's identity — never the customer's
 * name, phone or address (D19).
 */
final class OrderNotifications
{
    /** Status moves the customer is told about (§39); measuring and pending are not. */
    private const CUSTOMER_STATUSES = [
        'accepted' => NotificationType::ORDER_ACCEPTED,
        'rejected' => NotificationType::ORDER_REJECTED,
        'pickup' => NotificationType::ORDER_PICKUP,
        'received' => NotificationType::ORDER_RECEIVED,
        'washing' => NotificationType::ORDER_WASHING,
        'drying' => NotificationType::ORDER_DRYING,
        'ready' => NotificationType::ORDER_READY,
        'delivering' => NotificationType::ORDER_DELIVERING,
        'completed' => NotificationType::ORDER_COMPLETED,
    ];

    public function __construct(
        private readonly RecipientResolver $recipients,
        private readonly NotificationPublisher $publisher,
    ) {}

    /** Which notification a history row produces, if any. */
    public static function typeFor(OrderStatusHistory $row): ?NotificationType
    {
        $event = $row->metadata['event'] ?? null;
        $byCustomer = ($row->metadata['actor_role'] ?? null) === 'customer';

        return match (true) {
            $event === 'created' => $byCustomer ? NotificationType::ORDER_NEW : null,
            $event === 'final_priced' => NotificationType::ORDER_FINAL_PRICED,
            $event === 'final_price_confirmed' => $byCustomer ? NotificationType::ORDER_PRICE_CONFIRMED : null,
            $event === 'final_price_declined' => NotificationType::ORDER_PRICE_DECLINED,
            $row->to_status === OrderStatus::CANCELLED => $byCustomer ? NotificationType::ORDER_CANCELLED_BY_CUSTOMER : NotificationType::ORDER_CANCELLED,
            default => self::CUSTOMER_STATUSES[$row->to_status->value] ?? null,
        };
    }

    public function forHistory(OrderStatusHistory $row): int
    {
        $type = self::typeFor($row);
        if ($type === null) {
            return 0;
        }

        $order = Order::withoutGlobalScopes()->with(['factory' => fn ($q) => $q->withTrashed()])->findOrFail($row->order_id);
        $data = $type->audience() === Audience::CUSTOMER
            ? [
                ...$this->customerOrder($order),
                'status' => $row->to_status->value,
                'final_total' => $type === NotificationType::ORDER_FINAL_PRICED ? ($row->metadata['final_total'] ?? $order->final_total) : null,
                // The reason is the customer's own business (it is on their order screen).
                'reason' => in_array($type, [NotificationType::ORDER_REJECTED, NotificationType::ORDER_CANCELLED], true) ? $row->note : null,
            ]
            : [...$this->staffOrder($order), 'status' => $row->to_status->value];

        return $this->publisher->publish($type, array_filter($data, fn ($v) => $v !== null), $order->factory_id,
            'order_status_history:'.$row->id, $this->recipients->for($type->audience(), $order));
    }

    /** A completed customer payment (not refunds) — §39 "payment received". */
    public function forPayment(Payment $payment): int
    {
        if ($payment->type !== PaymentType::PAYMENT || $payment->status !== PaymentStatus::COMPLETED) {
            return 0;
        }

        $order = Order::withoutGlobalScopes()->with(['factory' => fn ($q) => $q->withTrashed()])->findOrFail($payment->order_id);
        $type = NotificationType::PAYMENT_RECEIVED;

        return $this->publisher->publish($type, [...$this->customerOrder($order), 'amount' => $payment->amount], $order->factory_id,
            'payment:'.$payment->id, $this->recipients->for($type->audience(), $order));
    }

    /** @return array<string, scalar> */
    private function customerOrder(Order $order): array
    {
        return ['order_id' => $order->id, 'order_number' => $order->order_number, 'factory_name' => $order->factory->display_name];
    }

    /** @return array<string, scalar> */
    private function staffOrder(Order $order): array
    {
        return ['order_id' => $order->id, 'order_number' => $order->order_number];
    }
}
