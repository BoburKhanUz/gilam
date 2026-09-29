<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** GET organization/exports/payments — the journal's filters (ListPaymentsRequest) without paging. */
class ExportPaymentsRequest extends FormRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return [
            ...$this->periodRules(),
            'method' => ['sometimes', Rule::enum(PaymentMethod::class)],
            'type' => ['sometimes', Rule::enum(PaymentType::class)],
        ];
    }
}
