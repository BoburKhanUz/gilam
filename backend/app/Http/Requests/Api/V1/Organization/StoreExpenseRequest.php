<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Reports\ReportPeriod;
use App\Enums\ExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST organization/expenses (JSON or multipart with `receipt`). The server
 * sets the factory, creator and timestamps.
 */
class StoreExpenseRequest extends FormRequest
{
    public const MAX_AMOUNT = 10_000_000_000;

    public const EARLIEST_DATE = '2020-01-01';

    /** @return array<string, list<mixed>> */
    public static function fieldRules(): array
    {
        return [
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            // Business date: not in the future (Asia/Tashkent).
            'spent_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST_DATE, 'before_or_equal:'.ReportPeriod::today()->format('Y-m-d')],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            ...array_fill_keys(['factory_id', 'created_by', 'updated_by', 'deleted_by', 'deleted_at', 'created_at', 'updated_at'], ['prohibited']),
        ];
    }

    /** jpg / png / webp / pdf, at most 5 MB. */
    public static function receiptRules(bool $required): array
    {
        return [$required ? 'required' : 'sometimes', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];
    }

    public function rules(): array
    {
        return [...self::fieldRules(), 'receipt' => self::receiptRules(required: false)];
    }
}
