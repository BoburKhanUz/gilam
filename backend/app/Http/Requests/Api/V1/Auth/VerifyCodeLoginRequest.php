<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** The code from the Telegram bot or an SMS, with the app's secret. */
class VerifyCodeLoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // A pasted "482 915" is the same code.
        if (is_string($this->input('code'))) {
            $this->merge(['code' => preg_replace('/\s+/', '', $this->input('code'))]);
        }
    }

    public function rules(): array
    {
        return [
            'request' => ['required', 'string', 'max:128'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'The code has 6 digits.'];
    }
}
