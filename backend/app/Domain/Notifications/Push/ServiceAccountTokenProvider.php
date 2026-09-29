<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Contracts\Cache\Repository as Cache;
use JsonException;

/**
 * Reads the service-account JSON from FIREBASE_CREDENTIALS_PATH (a file
 * mounted at runtime — never committed, never in an image, never logged)
 * and caches the short-lived access token until shortly before it expires.
 */
final class ServiceAccountTokenProvider implements AccessTokenProvider
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** @var array<string, mixed>|null */
    private ?array $key = null;

    public function __construct(
        private readonly ?string $credentialsPath,
        private readonly ?string $projectIdOverride,
        private readonly Cache $cache,
    ) {}

    public function accessToken(): string
    {
        return $this->cache->remember('push:fcm:access-token', 3000, function (): string {
            $token = (new ServiceAccountCredentials(self::SCOPE, $this->key()))->fetchAuthToken();
            if (! is_array($token) || ! is_string($token['access_token'] ?? null)) {
                throw new PushFailed('FCM: no access token for the service account.');
            }

            return $token['access_token'];
        });
    }

    public function projectId(): string
    {
        $project = $this->projectIdOverride ?: ($this->key()['project_id'] ?? null);
        if (! is_string($project) || $project === '') {
            throw new PushFailed('FCM: the Firebase project id is not configured.');
        }

        return $project;
    }

    /** @return array<string, mixed> */
    private function key(): array
    {
        if ($this->key !== null) {
            return $this->key;
        }
        if ($this->credentialsPath === null || $this->credentialsPath === '' || ! is_readable($this->credentialsPath)) {
            throw new PushFailed('FCM: FIREBASE_CREDENTIALS_PATH is not set or not readable.');
        }
        try {
            $key = json_decode((string) file_get_contents($this->credentialsPath), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new PushFailed('FCM: the service-account file is not valid JSON.');
        }

        return $this->key = is_array($key) ? $key : throw new PushFailed('FCM: the service-account file is not a JSON object.');
    }
}
