<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sign-ins waiting for a code from the Telegram bot
 * (docs/architecture/TELEGRAM_LOGIN.md). One sign-in is one cache record:
 *
 *   start()     the app gets a secret `request` and a `start` token for the bot link
 *   openChat()  the customer pressed Start: the chat belongs to that sign-in
 *   issueCode() the customer shared their own number: a 6-digit code
 *   redeem()    the app sends `request` + code, once
 */
final class TelegramLogins extends CodeLogins
{
    /** Codes for one phone number within the window. */
    public const MAX_CODES = 5;

    public const CODE_WINDOW_SECONDS = 15 * 60;

    protected static function prefix(): string
    {
        return 'telegram-login';
    }

    protected function expired(): CodeLoginRefused
    {
        return CodeLoginRefused::telegramExpired();
    }

    /** @return array{request: string, start: string, expires_at: string} */
    public function start(string $locale, string $deviceName): array
    {
        $request = Str::random(64);
        $start = Str::random(32);
        $id = hash('sha256', $request);
        $expiresAt = now()->addSeconds(self::TTL_SECONDS);

        Cache::put(self::key('request', $id), ['locale' => $locale, 'device_name' => $deviceName], $expiresAt);
        Cache::put(self::key('start', hash('sha256', $start)), $id, $expiresAt);

        return ['request' => $request, 'start' => $start, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /** The bot link was opened: this chat now belongs to that sign-in. Its language, or null when it has expired. */
    public function openChat(int $chatId, string $start): ?string
    {
        $id = Cache::get(self::key('start', hash('sha256', $start)));
        $login = is_string($id) ? $this->find($id) : null;

        if ($login === null) {
            return null;
        }

        Cache::put(self::key('chat', (string) $chatId), $id, now()->addSeconds(self::TTL_SECONDS));

        return $login['locale'];
    }

    /** The language of the sign-in this chat belongs to; null when there is none. */
    public function localeOf(int $chatId): ?string
    {
        return $this->ofChat($chatId)[1]['locale'] ?? null;
    }

    /**
     * A new code for the chat's sign-in; it replaces an earlier one.
     *
     * @return string|null null when this phone has had too many codes
     */
    public function issueCode(int $chatId, string $phone, string $name): ?string
    {
        [$id, $login] = $this->ofChat($chatId) ?? throw $this->expired();

        if (RateLimiter::hit('telegram-login-codes:'.hash('sha256', $phone), self::CODE_WINDOW_SECONDS) > self::MAX_CODES) {
            return null;
        }

        $code = $this->putCode($id, $login, $phone, $name);
        Cache::put(self::key('chat', (string) $chatId), $id, now()->addSeconds(self::TTL_SECONDS));

        return $code;
    }

    /** @return array{0: string, 1: array<string, mixed>}|null */
    private function ofChat(int $chatId): ?array
    {
        $id = Cache::get(self::key('chat', (string) $chatId));
        $login = is_string($id) ? $this->find($id) : null;

        return $login === null ? null : [$id, $login];
    }
}
