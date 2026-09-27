<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use App\Http\Requests\Api\V1\Concerns\OrderInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A measurement of one order item: the estimate correction
 * (PATCH …/items/{item}) or the factory's final measurement
 * (POST …/items/{item}/measurement). Amounts are always the server's.
 */
class MeasurementRequest extends FormRequest
{
    use MeasurementInput;

    public function rules(): array
    {
        return [
            ...self::measurementRules(''),
            ...self::forbiddenMoney(),
            ...OrderInput::prohibited(['service_id', 'estimated_amount', 'final_amount', 'measured_by', 'measured_at']),
        ];
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} */
    public function measurement(): array
    {
        return [$this->validated('length'), $this->validated('width'), $this->validated('quantity')];
    }
}
