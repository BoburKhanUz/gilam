<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Customer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH customer/addresses/{address}. Coordinates change together.
 * is_default is changed only through POST …/default.
 */
class UpdateAddressRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...StoreAddressRequest::fieldRules(required: false),
            ...array_fill_keys([...StoreAddressRequest::PROHIBITED, 'is_default'], ['prohibited']),
        ];
    }

    public function messages(): array
    {
        return [
            'is_default.prohibited' => 'Use POST /customer/addresses/{address}/default to change the default address.',
            '*.prohibited' => 'The :attribute field cannot be set by the client.',
        ];
    }
}
