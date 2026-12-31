<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Customer;

use Illuminate\Foundation\Http\FormRequest;

/** POST customer/addresses — coordinates are required (never text-only). */
class StoreAddressRequest extends FormRequest
{
    /** @var list<string> */
    public const PROHIBITED = ['id', 'customer_profile_id', 'user_id', 'factory_id', 'created_at', 'updated_at'];

    public function rules(): array
    {
        return [
            ...self::fieldRules(required: true),
            'is_default' => ['sometimes', 'boolean'],
            ...array_fill_keys(self::PROHIBITED, ['prohibited']),
        ];
    }

    /** @return array<string, list<string>> */
    public static function fieldRules(bool $required): array
    {
        $presence = $required ? 'required' : 'sometimes';

        return [
            'district_id' => ['sometimes', 'nullable', 'integer', 'exists:districts,id'],
            'title' => [$presence, 'string', 'min:1', 'max:60'],
            'address_line' => [$presence, 'string', 'min:3', 'max:255'],
            'apartment' => ['sometimes', 'nullable', 'string', 'max:20'],
            'entrance' => ['sometimes', 'nullable', 'string', 'max:20'],
            'floor' => ['sometimes', 'nullable', 'string', 'max:10'],
            // On update the pair changes together: one without the other is refused.
            'latitude' => [$required ? 'required' : 'required_with:longitude', 'numeric', 'between:-90,90', 'decimal:0,6'],
            'longitude' => [$required ? 'required' : 'required_with:latitude', 'numeric', 'between:-180,180', 'decimal:0,6'],
            'delivery_notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['*.prohibited' => 'The :attribute field cannot be set by the client.'];
    }
}
