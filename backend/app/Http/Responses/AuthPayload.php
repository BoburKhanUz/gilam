<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Http\Resources\UserResource;
use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

/** The body of every sign-in that issues a token (register, login, the two-factor step). */
final class AuthPayload
{
    /** @return array<string, mixed> */
    public static function of(User $user, NewAccessToken $token): array
    {
        return [
            'user' => new UserResource($user),
            'token' => [
                'type' => 'Bearer',
                'access_token' => $token->plainTextToken,
                'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            ],
        ];
    }
}
