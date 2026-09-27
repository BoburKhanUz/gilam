<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * PUT organization/settings/working-hours — the whole week, ISO days 1–7 each
 * exactly once; a day is closed or open with opens_at < closes_at (HH:MM).
 */
class ReplaceWorkingHoursRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'days' => ['required', 'array', 'size:7'],
            'days.*' => ['required', 'array:day_of_week,opens_at,closes_at,is_closed'],
            'days.*.day_of_week' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.is_closed' => ['required', 'boolean'],
            'days.*.opens_at' => ['nullable', 'required_if:days.*.is_closed,false', 'date_format:H:i'],
            'days.*.closes_at' => ['nullable', 'required_if:days.*.is_closed,false', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('days', []) as $i => $day) {
                if (! filter_var($day['is_closed'], FILTER_VALIDATE_BOOLEAN) && $day['opens_at'] >= $day['closes_at']) {
                    $validator->errors()->add("days.{$i}.closes_at", 'The closing time must be later than the opening time.');
                }
            }
        }];
    }

    /** @return list<array{day_of_week: int, opens_at: ?string, closes_at: ?string, is_closed: bool}> */
    public function days(): array
    {
        return array_map(function (array $day) {
            $closed = filter_var($day['is_closed'], FILTER_VALIDATE_BOOLEAN);

            return [
                'day_of_week' => (int) $day['day_of_week'],
                'opens_at' => $closed ? null : $day['opens_at'],
                'closes_at' => $closed ? null : $day['closes_at'],
                'is_closed' => $closed,
            ];
        }, array_values($this->validated('days')));
    }
}
