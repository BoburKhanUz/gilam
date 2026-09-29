<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Notifications;

use App\Domain\Notifications\NotificationRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An FCM registration token of this session; the recipient is always the caller. */
class RegisterDeviceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:20', 'max:512', 'regex:/^[A-Za-z0-9:_\-.]+$/'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'locale' => ['required', Rule::in(NotificationRenderer::LOCALES)],
            'user_id' => ['prohibited'],
        ];
    }
}
