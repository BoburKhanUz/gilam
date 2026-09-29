<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;

/**
 * Firebase Cloud Messaging HTTP v1 (D1, D2). The endpoint host is fixed
 * here, never taken from input (no SSRF surface).
 */
final class FcmPushSender implements PushSender
{
    public const ENDPOINT = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    public function __construct(
        private readonly AccessTokenProvider $auth,
        private readonly Http $http,
        private readonly int $timeoutSeconds = 10,
    ) {}

    public function send(string $token, PushMessage $message): PushOutcome
    {
        try {
            $response = $this->http
                ->withToken($this->auth->accessToken())
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->post(sprintf(self::ENDPOINT, rawurlencode($this->auth->projectId())), [
                    'message' => [
                        'token' => $token,
                        'notification' => ['title' => $message->title, 'body' => $message->body],
                        'data' => $message->data,
                        'android' => ['priority' => 'high'],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new PushTemporarilyFailed('FCM unreachable.', previous: $e);
        }

        return $this->outcome($response);
    }

    private function outcome(Response $response): PushOutcome
    {
        $status = $response->status();
        if ($response->successful()) {
            return PushOutcome::SENT;
        }
        if ($status === 429 || $status >= 500) {
            throw new PushTemporarilyFailed("FCM temporarily refused ({$status}).");
        }
        if ($status === 404 || in_array('UNREGISTERED', $this->errorCodes($response), true)) {
            return PushOutcome::TOKEN_INVALID;
        }
        // A malformed token is reported as INVALID_ARGUMENT on message.token.
        if ($status === 400 && str_contains((string) json_encode($response->json('error.details')), 'message.token')) {
            return PushOutcome::TOKEN_INVALID;
        }

        throw new PushFailed("FCM refused the message ({$status}).");
    }

    /** @return list<string> */
    private function errorCodes(Response $response): array
    {
        $codes = [];
        foreach ((array) $response->json('error.details', []) as $detail) {
            if (is_array($detail) && is_string($detail['errorCode'] ?? null)) {
                $codes[] = $detail['errorCode'];
            }
        }

        return $codes;
    }
}
