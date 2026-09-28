<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Reports\ReportPeriod;
use App\Enums\ReportPeriodType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ?period=today|week|month|quarter|year|custom&date=Y-m-d&from=Y-m-d&to=Y-m-d
 * (docs/architecture/FINANCE_ANALYTICS.md §6.3). A preset takes an optional
 * anchor `date` (default today); `custom` takes from + to (≤ 366 days).
 * from + to without `period` is treated as custom (backward compatible).
 */
trait ReportPeriodInput
{
    /** @return array<string, list<mixed>> */
    protected function periodRules(): array
    {
        $presets = implode(',', ReportPeriodType::presets());

        return [
            'period' => ['sometimes', 'string', Rule::enum(ReportPeriodType::class)],
            'date' => ['sometimes', 'date_format:Y-m-d', 'prohibited_if:period,custom', 'prohibits:from,to'],
            'from' => ['required_if:period,custom', 'required_with:to', 'date_format:Y-m-d', 'prohibited_if:period,'.$presets],
            'to' => ['required_if:period,custom', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'prohibited_if:period,'.$presets],
        ];
    }

    protected function periodLengthCheck(): callable
    {
        return function (Validator $validator) {
            if ($validator->errors()->isEmpty() && is_string($this->input('from')) && is_string($this->input('to'))
                && ReportPeriod::date($this->input('from'))->diffInDays(ReportPeriod::date($this->input('to'))) >= ReportPeriod::MAX_DAYS) {
                $validator->errors()->add('to', 'The period cannot be longer than '.ReportPeriod::MAX_DAYS.' days.');
            }
        };
    }

    public function after(): array
    {
        return [$this->periodLengthCheck()];
    }

    /** The requested period; without any period input: today, or null when $defaultToday is false. */
    public function reportPeriod(bool $defaultToday = true): ?ReportPeriod
    {
        $type = $this->validated('period');
        $from = $this->validated('from');

        if ($type === null && $from === null && $this->validated('date') === null && ! $defaultToday) {
            return null;
        }

        if ($type === ReportPeriodType::CUSTOM->value || ($type === null && $from !== null)) {
            return ReportPeriod::custom(ReportPeriod::date($from), ReportPeriod::date($this->validated('to')));
        }

        $date = $this->validated('date');

        return ReportPeriod::containing(ReportPeriodType::from($type ?? ReportPeriodType::TODAY->value),
            $date === null ? ReportPeriod::today() : ReportPeriod::date($date));
    }
}
