<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/** OAuth2 access to FCM for the Firebase project (D2: google/auth service account). */
interface AccessTokenProvider
{
    public function accessToken(): string;

    public function projectId(): string;
}
