<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Support\Telegram\TelegramBotApi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/** An update from Telegram: anyone can reach the URL, only Telegram knows the secret header. */
class TelegramWebhookRequest extends FormRequest
{
    public const SECRET_HEADER = 'X-Telegram-Bot-Api-Secret-Token';

    /** Also asked by the `api` rate limiter, before the request is validated. */
    public static function isFromTelegram(Request $request): bool
    {
        return TelegramBotApi::configured()
            && hash_equals(TelegramBotApi::webhookSecret(), (string) $request->header(self::SECRET_HEADER, ''));
    }

    public function authorize(): bool
    {
        return self::isFromTelegram($this);
    }

    public function rules(): array
    {
        return [
            'update_id' => ['required', 'integer'],
            'message' => ['sometimes', 'array'],
        ];
    }
}
