<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** ?from=YYYY-MM-DD&to=YYYY-MM-DD — business-timezone dates, inclusive, max 366 days. Default: today. */
class DashboardRequest extends FormRequest
{
    public const MAX_DAYS = 366;

    public function rules(): array
    {
        return [
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->has('from')
                && $this->from()->diffInDays($this->to()) >= self::MAX_DAYS) {
                $validator->errors()->add('to', 'The period cannot be longer than '.self::MAX_DAYS.' days.');
            }
        }];
    }

    public function from(): CarbonImmutable
    {
        return $this->periodDate('from') ?? $this->today();
    }

    public function to(): CarbonImmutable
    {
        return $this->periodDate('to') ?? $this->today();
    }

    private function periodDate(string $key): ?CarbonImmutable
    {
        $value = $this->input($key);

        return is_string($value)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value, (string) config('platform.business_timezone'))
            : null;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('platform.business_timezone'))->startOfDay();
    }
}
