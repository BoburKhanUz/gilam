<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class StartSmsLoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            // Uzbek numbers only: messages abroad are expensive, and that is how SMS fraud earns.
            'phone' => ['required', 'string', 'regex:/^\+998[0-9]{9}$/'],
            // The language of the message, and a new account's language.
            'locale' => ['nullable', 'string', 'in:uz,ru'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'The phone must be an Uzbek number: +998 and 9 digits.'];
    }
}
