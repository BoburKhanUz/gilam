<?php

declare(strict_types=1);

namespace App\Support\Sms;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Text messages (docs/architecture/SMS_LOGIN.md §4). SMS_DRIVER chooses:
 *
 *   eskiz  Eskiz.uz, needs a contract
 *   log    nothing is sent, the message goes to the log — never in production
 *   empty  off
 */
final class SmsGateway
{
    private const ESKIZ_URL = 'https://notify.eskiz.uz/api/';

    private const ESKIZ_TOKEN_KEY = 'sms:eskiz-token';

    /** Eskiz tokens live 30 days. */
    private const ESKIZ_TOKEN_SECONDS = 25 * 24 * 60 * 60;

    public function __construct(private readonly HttpFactory $http) {}

    public function configured(): bool
    {
        return match (config('platform.sms.driver')) {
            'eskiz' => self::eskiz('email') !== '' && self::eskiz('password') !== '' && self::eskiz('from') !== '',
            'log' => ! app()->isProduction(),
            default => false,
        };
    }

    /**
     * @param  string  $phone  E.164
     *
     * @throws RuntimeException without the phone, the message or a credential in its text
     */
    public function send(string $phone, string $message): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('No SMS provider is configured.');
        }

        if (config('platform.sms.driver') === 'log') {
            Log::info('SMS not sent (SMS_DRIVER=log)', ['phone' => $phone, 'message' => $message]);

            return;
        }

        $body = ['mobile_phone' => ltrim($phone, '+'), 'message' => $message, 'from' => self::eskiz('from')];
        $response = $this->eskizCall('message/sms/send', $body, $this->eskizToken());

        if ($response->status() === 401) {
            // The token ended early (a new password at Eskiz).
            Cache::forget(self::ESKIZ_TOKEN_KEY);
            $response = $this->eskizCall('message/sms/send', $body, $this->eskizToken());
        }

        if (! $response->successful() || $response->json('status') === 'error') {
            throw new RuntimeException("Eskiz refused a message: HTTP {$response->status()}.");
        }
    }

    private function eskizToken(): string
    {
        $stored = Cache::get(self::ESKIZ_TOKEN_KEY);
        if (is_string($stored)) {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                // Written with an earlier APP_KEY.
            }
        }

        $response = $this->eskizCall('auth/login', ['email' => self::eskiz('email'), 'password' => self::eskiz('password')]);
        $token = $response->json('data.token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException("Eskiz refused the sign-in: HTTP {$response->status()}.");
        }
        Cache::put(self::ESKIZ_TOKEN_KEY, Crypt::encryptString($token), self::ESKIZ_TOKEN_SECONDS);

        return $token;
    }

    /** @param  array<string, string>  $body */
    private function eskizCall(string $path, array $body, ?string $token = null): Response
    {
        try {
            $http = $this->http->timeout(10)->acceptJson()->asForm();

            return ($token === null ? $http : $http->withToken($token))->post(self::ESKIZ_URL.$path, $body);
        } catch (Throwable) {
            throw new RuntimeException('Eskiz did not answer '.Str::afterLast($path, '/').'.');
        }
    }

    private static function eskiz(string $key): string
    {
        return trim((string) config('platform.sms.eskiz.'.$key));
    }
}
