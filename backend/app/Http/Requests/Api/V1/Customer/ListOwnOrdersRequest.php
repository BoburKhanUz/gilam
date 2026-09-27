<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Customer;

use App\Enums\OrderStatus;
use App\Http\Requests\Api\V1\Organization\ListRequest;

/** GET customer/orders?state=open|closed&per_page=&page= (Phase 8, G2). */
class ListOwnOrdersRequest extends ListRequest
{
    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true, 'search' => true]),
            'state' => ['sometimes', 'in:open,closed'],
        ];
    }

    /** @return list<string> the terminal statuses (completed, cancelled, rejected) */
    public static function closedStatuses(): array
    {
        return array_values(array_map(fn (OrderStatus $s) => $s->value,
            array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isTerminal())));
    }
}
