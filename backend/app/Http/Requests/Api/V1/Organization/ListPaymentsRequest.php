<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use Illuminate\Validation\Rule;

/**
 * ?period=&date=&from=&to=&method=&type=&per_page=&page= — the period
 * (ReportPeriodInput, business-timezone days on paid_at) is optional:
 * without one the journal covers all time.
 */
class ListPaymentsRequest extends ListRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true, 'search' => true]),
            ...$this->periodRules(),
            'method' => ['sometimes', Rule::enum(PaymentMethod::class)],
            'type' => ['sometimes', Rule::enum(PaymentType::class)],
        ];
    }
}
