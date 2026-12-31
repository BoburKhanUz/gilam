<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Customer sign-ins that wait for a 6-digit code, from the Telegram bot
 * (TelegramLogins) or in an SMS (SmsLogins). One sign-in is one cache record.
 *
 * A code only works together with `request`, the secret of the app that
 * started the sign-in. Keys are SHA-256 hashes and the code is a keyed HMAC,
 * so the cache never holds a usable value.
 */
abstract class CodeLogins
{
    /** How long a sign-in may take; counted again when a code is issued. */
    public const TTL_SECONDS = 600;

    public const CODE_TTL_SECONDS = 300;

    /** Wrong codes for one sign-in before it ends. */
    public const MAX_ATTEMPTS = 5;

    /** Separates the cache keys of the kinds of sign-in. */
    abstract protected static function prefix(): string;

    abstract protected function expired(): CodeLoginRefused;

    /**
     * The verified phone behind a sign-in; it works once.
     *
     * @return array{phone: string, name: string, locale: string, device_name: string}
     *
     * @throws CodeLoginRefused 401 for an unknown, expired, used or exhausted sign-in
     * @throws ValidationException 422 for a wrong or expired code (attempts remain)
     */
    public function redeem(string $request, string $code): array
    {
        $id = hash('sha256', $request);
        $login = $this->find($id) ?? throw $this->expired();

        // Counted before the comparison: parallel guesses share the limit.
        $attempt = RateLimiter::hit(self::key('attempts', $id), self::TTL_SECONDS * 2);
        $valid = $attempt <= self::MAX_ATTEMPTS
            && isset($login['code'], $login['phone'], $login['name'])
            && $login['code_expires_at'] > now()->getTimestamp()
            && hash_equals($login['code'], self::codeHash($id, $code));

        if (! $valid) {
            if ($attempt >= self::MAX_ATTEMPTS) {
                Cache::forget(self::key('request', $id));

                throw $this->expired();
            }

            throw ValidationException::withMessages(['code' => ['The code is not valid.']]);
        }

        // add() succeeds for one of two parallel requests with the right code.
        if (! Cache::add(self::key('used', $id), true, now()->addSeconds(self::TTL_SECONDS * 2))) {
            throw $this->expired();
        }
        Cache::forget(self::key('request', $id));

        return ['phone' => $login['phone'], 'name' => $login['name'], 'locale' => $login['locale'], 'device_name' => $login['device_name']];
    }

    /**
     * Gives the sign-in a new code; it replaces an earlier one.
     *
     * @param  array<string, mixed>  $login
     */
    protected function putCode(string $id, array $login, string $phone, string $name): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::key('request', $id), [
            ...$login,
            'phone' => $phone,
            'name' => $name,
            'code' => self::codeHash($id, $code),
            'code_expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS)->getTimestamp(),
        ], now()->addSeconds(self::TTL_SECONDS));

        return $code;
    }

    /** @return array<string, mixed>|null */
    protected function find(string $id): ?array
    {
        $login = Cache::get(self::key('request', $id));

        return is_array($login) ? $login : null;
    }

    protected static function key(string $kind, string $id): string
    {
        return static::prefix().":{$kind}:{$id}";
    }

    private static function codeHash(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, (string) config('app.key'));
    }
}
