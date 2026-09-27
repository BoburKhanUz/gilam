<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Public registration. Always creates a CUSTOMER; privileged fields are rejected. */
class RegisterRequest extends FormRequest
{
    /** Fields a client must never be able to set on its own account. */
    public const PROHIBITED_FIELDS = ['role', 'status', 'permissions', 'factory_id', 'owner_id', 'employee_id', 'is_admin'];

    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'phone' => is_string($this->input('phone')) ? PhoneNumber::normalize($this->input('phone')) : null,
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : null,
        ], fn ($value) => $value !== null));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:'.PhoneNumber::E164_PATTERN, Rule::unique('users', 'phone')],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:100'],
            ...array_fill_keys(self::PROHIBITED_FIELDS, ['prohibited']),
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'The phone must be a valid international number, e.g. +998901234567.',
            '*.prohibited' => 'The :attribute field cannot be set by the client.',
        ];
    }
}
