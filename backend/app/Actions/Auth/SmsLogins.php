<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Support\Sms\SmsGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Sign-ins with a code sent by SMS (docs/architecture/SMS_LOGIN.md). The
 * answer is the same whether or not the phone has an account.
 */
final class SmsLogins extends CodeLogins
{
    /** Between two messages to one phone. */
    public const RESEND_SECONDS = 60;

    /** Messages to one phone within the window: each costs money and reaches its owner. */
    public const MAX_MESSAGES = 5;

    public const MESSAGE_WINDOW_SECONDS = 60 * 60;

    /** Until the customer says how to address them, right after the first sign-in. */
    private const NEW_ACCOUNT_NAME = ['uz' => 'Mijoz', 'ru' => 'Клиент'];

    public function __construct(private readonly SmsGateway $sms) {}

    protected static function prefix(): string
    {
        return 'sms-login';
    }

    protected function expired(): CodeLoginRefused
    {
        return CodeLoginRefused::smsExpired();
    }

    /**
     * Sends a code to the phone.
     *
     * @return array{request: string, expires_at: string, resend_in: int}
     *
     * @throws CodeLoginRefused 503 without a provider, or when it did not take the message
     * @throws TooManyRequestsHttpException 429 when the phone has just had a message, or too many
     */
    public function start(string $phone, string $locale, string $deviceName): array
    {
        if (! $this->sms->configured()) {
            throw CodeLoginRefused::smsUnavailable();
        }

        $phoneKey = hash('sha256', $phone);
        $sentKey = self::key('messages', $phoneKey);
        if (RateLimiter::tooManyAttempts($sentKey, self::MAX_MESSAGES)) {
            throw self::wait(RateLimiter::availableIn($sentKey));
        }
        // add() lets one of several parallel requests through.
        $pauseKey = self::key('pause', $phoneKey);
        if (! Cache::add($pauseKey, now()->getTimestamp() + self::RESEND_SECONDS, self::RESEND_SECONDS)) {
            throw self::wait((int) Cache::get($pauseKey) - now()->getTimestamp());
        }

        $request = Str::random(64);
        $id = hash('sha256', $request);
        $code = $this->putCode($id, ['locale' => $locale, 'device_name' => $deviceName], $phone, self::NEW_ACCOUNT_NAME[$locale]);

        try {
            $this->sms->send($phone, __('sms_login.code', ['code' => $code], $locale));
        } catch (Throwable $e) {
            // Nothing arrived: the customer may try again at once.
            Cache::forget(self::key('request', $id));
            Cache::forget($pauseKey);
            report($e);

            throw CodeLoginRefused::smsUnavailable();
        }
        RateLimiter::hit($sentKey, self::MESSAGE_WINDOW_SECONDS);

        return [
            'request' => $request,
            'expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS)->toIso8601String(),
            'resend_in' => self::RESEND_SECONDS,
        ];
    }

    private static function wait(int $seconds): TooManyRequestsHttpException
    {
        return new TooManyRequestsHttpException(max(1, $seconds), 'A code was sent to this phone; try again later.');
    }
}
