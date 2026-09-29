<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\ExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** GET organization/exports/expenses — the expense list's filters (ListExpensesRequest) without paging. */
class ExportExpensesRequest extends FormRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return [
            ...$this->periodRules(),
            'category' => ['sometimes', Rule::enum(ExpenseCategory::class)],
        ];
    }
}
