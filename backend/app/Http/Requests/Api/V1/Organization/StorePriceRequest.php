<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/** POST organization/services/{service}/prices — whole UZS, effective immediately. */
class StorePriceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:0', 'max:'.FactoryFieldRules::MAX_MONEY],
        ];
    }

    public function amount(): int
    {
        return (int) $this->validated('amount');
    }
}
