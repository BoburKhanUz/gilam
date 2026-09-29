<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Notifications;

use Illuminate\Foundation\Http\FormRequest;

class RemoveDeviceRequest extends FormRequest
{
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:512']];
    }
}
