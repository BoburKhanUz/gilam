<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\ExpenseCategory;
use Illuminate\Validation\Rule;

/**
 * ?period=&date=&from=&to=&category=&per_page=&page= — the period
 * (ReportPeriodInput, on spent_on) is optional: without one, all time.
 */
class ListExpensesRequest extends ListRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true, 'search' => true]),
            ...$this->periodRules(),
            'category' => ['sometimes', Rule::enum(ExpenseCategory::class)],
        ];
    }
}
