<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\PaymentMethod;
use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST organization/orders/{order}/refunds — a completed refund, at most the order's credit. */
class RecordRefundRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:'.FactoryFieldRules::MAX_MONEY],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            ...array_fill_keys(['type', 'status', 'paid_at', 'order_id', 'factory_id', 'created_by', 'remaining_amount', 'paid_amount', 'credit_amount'], ['prohibited']),
        ];
    }
}
