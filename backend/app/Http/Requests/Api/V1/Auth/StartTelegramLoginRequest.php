<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class StartTelegramLoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // The language the bot answers in, and a new account's language.
            'locale' => ['nullable', 'string', 'in:uz,ru'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
