<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-ins waiting for a code from the Telegram bot
 * (docs/architecture/TELEGRAM_LOGIN.md). One sign-in is one cache record:
 *
 *   start()     the app gets a secret `request` and a `start` token for the bot link
 *   openChat()  the customer pressed Start: the chat belongs to that sign-in
 *   issueCode() the customer shared their own number: a 6-digit code
 *   redeem()    the app sends `request` + code, once
 *
 * A code only works together with the secret of the app that started the
 * sign-in. Keys are SHA-256 hashes and the code is a keyed HMAC, so the
 * cache never holds a usable value.
 */
final class TelegramLogins
{
    /** How long a sign-in may take; counted again when a code is issued. */
    public const TTL_SECONDS = 600;

    public const CODE_TTL_SECONDS = 300;

    /** Wrong codes for one sign-in before it ends. */
    public const MAX_ATTEMPTS = 5;

    /** Codes for one phone number within the window. */
    public const MAX_CODES = 5;

    public const CODE_WINDOW_SECONDS = 15 * 60;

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
        [$id, $login] = $this->ofChat($chatId) ?? throw TelegramLoginRefused::expired();

        if (RateLimiter::hit('telegram-login-codes:'.hash('sha256', $phone), self::CODE_WINDOW_SECONDS) > self::MAX_CODES) {
            return null;
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addSeconds(self::TTL_SECONDS);
        Cache::put(self::key('request', $id), [
            ...$login,
            'phone' => $phone,
            'name' => $name,
            'code' => self::codeHash($id, $code),
            'code_expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS)->getTimestamp(),
        ], $expiresAt);
        Cache::put(self::key('chat', (string) $chatId), $id, $expiresAt);

        return $code;
    }

    /**
     * The verified phone behind a sign-in; it works once.
     *
     * @return array{phone: string, name: string, locale: string, device_name: string}
     *
     * @throws TelegramLoginRefused 401 for an unknown, expired, used or exhausted sign-in
     * @throws ValidationException 422 for a wrong or expired code (attempts remain)
     */
    public function redeem(string $request, string $code): array
    {
        $id = hash('sha256', $request);
        $login = $this->find($id) ?? throw TelegramLoginRefused::expired();

        // Counted before the comparison: parallel guesses share the limit.
        $attempt = RateLimiter::hit(self::key('attempts', $id), self::TTL_SECONDS * 2);
        $valid = $attempt <= self::MAX_ATTEMPTS
            && isset($login['code'], $login['phone'], $login['name'])
            && $login['code_expires_at'] > now()->getTimestamp()
            && hash_equals($login['code'], self::codeHash($id, $code));

        if (! $valid) {
            if ($attempt >= self::MAX_ATTEMPTS) {
                Cache::forget(self::key('request', $id));

                throw TelegramLoginRefused::expired();
            }

            throw ValidationException::withMessages(['code' => ['The code is not valid.']]);
        }

        // add() succeeds for one of two parallel requests with the right code.
        if (! Cache::add(self::key('used', $id), true, now()->addSeconds(self::TTL_SECONDS * 2))) {
            throw TelegramLoginRefused::expired();
        }
        Cache::forget(self::key('request', $id));

        return ['phone' => $login['phone'], 'name' => $login['name'], 'locale' => $login['locale'], 'device_name' => $login['device_name']];
    }

    /** @return array{0: string, 1: array<string, mixed>}|null */
    private function ofChat(int $chatId): ?array
    {
        $id = Cache::get(self::key('chat', (string) $chatId));
        $login = is_string($id) ? $this->find($id) : null;

        return $login === null ? null : [$id, $login];
    }

    /** @return array<string, mixed>|null */
    private function find(string $id): ?array
    {
        $login = Cache::get(self::key('request', $id));

        return is_array($login) ? $login : null;
    }

    private static function key(string $kind, string $id): string
    {
        return "telegram-login:{$kind}:{$id}";
    }

    private static function codeHash(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, (string) config('app.key'));
    }
}
