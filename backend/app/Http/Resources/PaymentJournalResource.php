<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;

/** A payments-journal row: the payment plus its order's customer (Phase 9, G6). @mixin Payment */
class PaymentJournalResource extends PaymentResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'customer' => ['id' => $this->order->factoryCustomer->id, 'name' => $this->order->factoryCustomer->name],
        ];
    }
}
