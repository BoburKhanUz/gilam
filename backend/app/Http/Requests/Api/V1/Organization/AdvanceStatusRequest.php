<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Orders\OrderWorkflow;
use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST organization/orders/{order}/status — progress statuses only (accept/reject/cancel have their own actions). */
class AdvanceStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_map(fn (OrderStatus $s) => $s->value, OrderWorkflow::PROGRESS))],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function targetStatus(): OrderStatus
    {
        return OrderStatus::from($this->validated('status'));
    }
}
