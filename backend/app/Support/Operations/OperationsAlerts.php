<?php

declare(strict_types=1);

namespace App\Support\Operations;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Str;
use Throwable;

/**
 * Production alerting (Phase 16, Q7): the external heartbeat ping and
 * Telegram messages. Nothing here may carry request data or personal data:
 * messages name the failing checks with a short, sanitised reason.
 */
final class OperationsAlerts
{
    private const COOLDOWN_PREFIX = 'ops:alert-sent:';

    private const FAILING_PREFIX = 'ops:failing:';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly CacheFactory $cache,
    ) {}

    /** Requests the dead-man's-switch URL; true when it answered 2xx (false when not configured). */
    public function pingHeartbeat(): bool
    {
        $url = config('ops.heartbeat.url');

        if (! is_string($url) || $url === '') {
            return false;
        }

        try {
            return $this->http->timeout(10)->get($url)->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Sends $text under $key at most once per cooldown and remembers that $key
     * is failing, so recovered() can announce the recovery once.
     */
    public function failing(string $key, string $text): bool
    {
        $store = $this->store();
        rescue(fn () => $store->forever(self::FAILING_PREFIX.$key, true), report: false);

        return $this->sendOnce($key, $text);
    }

    /** A one-off warning (no recovery message), at most once per cooldown. */
    public function warning(string $key, string $text): bool
    {
        return $this->sendOnce('warning:'.$key, $text);
    }

    /** Announces a recovery once if $key was failing; false when it was not. */
    public function recovered(string $key, string $text): bool
    {
        $store = $this->store();
        $wasFailing = (bool) rescue(fn () => $store->pull(self::FAILING_PREFIX.$key), false, report: false);

        if (! $wasFailing) {
            return false;
        }

        rescue(fn () => $store->forget(self::COOLDOWN_PREFIX.$key), report: false);

        return $this->send($text);
    }

    /** "QueryException: SQLSTATE[08006] …" — short, without SQL, bindings or connection details. */
    public static function reason(Throwable $e): string
    {
        $message = preg_replace('/\s*\((Connection|SQL): .*$/s', '', $e->getMessage()) ?? '';
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? '');

        return class_basename($e).($message !== '' ? ': '.Str::limit($message, 160) : '');
    }

    private function sendOnce(string $key, string $text): bool
    {
        $store = $this->store();
        $minutes = max(1, (int) config('ops.alerts.cooldown_minutes'));

        // add() is false while the previous alert's cooldown is still running.
        $first = rescue(fn () => $store->add(self::COOLDOWN_PREFIX.$key, true, now()->addMinutes($minutes)), true, report: false);

        return $first && $this->send($text);
    }

    private function send(string $text): bool
    {
        $token = config('ops.alerts.telegram_bot_token');
        $chat = config('ops.alerts.telegram_chat_id');

        if (! is_string($token) || $token === '' || ! filled($chat)) {
            return false;
        }

        $prefix = '['.config('app.env').'] '.config('app.name').': ';

        try {
            return $this->http->timeout(10)->asJson()->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => (string) $chat,
                'text' => Str::limit($prefix.$text, 3500),
                'disable_web_page_preview' => true,
            ])->successful();
        } catch (Throwable) {
            // Never let the token-bearing URL reach logs or error reports.
            return false;
        }
    }

    private function store(): Repository
    {
        return $this->cache->store((string) config('ops.alerts.store'));
    }
}
