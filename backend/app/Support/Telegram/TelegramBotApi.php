<?php

declare(strict_types=1);

namespace App\Support\Telegram;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Calls to the Bot API as the customer sign-in bot — only the telegram-login:* commands make them. */
final class TelegramBotApi
{
    public function __construct(private readonly HttpFactory $http) {}

    /** The bot's configuration is complete: the app may offer the sign-in. */
    public static function configured(): bool
    {
        return self::token() !== '' && self::username() !== '';
    }

    public static function username(): string
    {
        return ltrim(trim((string) config('platform.auth.telegram.bot_username')), '@');
    }

    /**
     * What Telegram sends back in X-Telegram-Bot-Api-Secret-Token, derived
     * from the bot token so there is no second secret to keep.
     */
    public static function webhookSecret(): string
    {
        return hash_hmac('sha256', 'telegram-login-webhook|'.self::token(), (string) config('app.key'));
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return mixed `result` of the answer
     *
     * @throws RuntimeException without the request URL: it contains the token
     */
    public function call(string $method, array $parameters = [], int $timeout = 10): mixed
    {
        try {
            $response = $this->http->timeout($timeout)->asJson()->post('https://api.telegram.org/bot'.self::token().'/'.$method, $parameters);
        } catch (Throwable) {
            throw new RuntimeException("Telegram did not answer {$method}.");
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException("Telegram refused {$method}: ".Str::limit((string) $response->json('description', "HTTP {$response->status()}"), 200));
        }

        return $response->json('result');
    }

    private static function token(): string
    {
        return trim((string) config('platform.auth.telegram.bot_token'));
    }
}
