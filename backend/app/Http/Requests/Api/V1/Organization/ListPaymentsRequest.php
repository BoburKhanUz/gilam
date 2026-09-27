<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use Illuminate\Validation\Rule;

/** ?from=&to=&method=&type=&per_page=&page= (dates: business-timezone days, inclusive, on paid_at). */
class ListPaymentsRequest extends ListRequest
{
    use BusinessDateRange;

    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true, 'search' => true]),
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'method' => ['sometimes', Rule::enum(PaymentMethod::class)],
            'type' => ['sometimes', Rule::enum(PaymentType::class)],
        ];
    }
}
