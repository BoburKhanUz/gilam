<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\AuthenticateUser;
use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\RegisterCustomer;
use App\Events\Auth\UserLoggedOut;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/** Endpoint reference: docs/api/v1/auth.md and docs/api/openapi.yaml */
class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterCustomer $register): JsonResponse
    {
        ['user' => $user, 'token' => $token] = $register->handle(
            $request->safe()->only(['name', 'phone', 'email', 'password']),
            $this->deviceName($request),
            $request->ip(),
        );

        return ApiResponse::success($this->authPayload($user, $token), 'Registration successful.', 201);
    }

    public function login(LoginRequest $request, AuthenticateUser $authenticate): JsonResponse
    {
        ['user' => $user, 'token' => $token] = $authenticate->handle(
            $request->string('login')->toString(),
            $request->string('password')->toString(),
            $this->deviceName($request),
            $request->ip(),
        );

        return ApiResponse::success($this->authPayload($user, $token), 'Login successful.');
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();
        $tokenId = $token instanceof PersonalAccessToken ? $token->getKey() : null;

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        UserLoggedOut::dispatch($user, $tokenId, $request->ip());

        return ApiResponse::success(message: 'Logged out.');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(['user' => new UserResource($request->user())]);
    }

    public function changePassword(ChangePasswordRequest $request, ChangePassword $changePassword): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        $changePassword->handle(
            $user,
            $request->string('password')->toString(),
            $token instanceof PersonalAccessToken ? $token->getKey() : null,
            $request->ip(),
        );

        return ApiResponse::success(message: 'Password changed. Other devices have been signed out.');
    }

    /** @return array<string, mixed> */
    private function authPayload(User $user, NewAccessToken $token): array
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

    private function deviceName(Request $request): string
    {
        return $request->string('device_name')->trim()->toString() ?: 'unknown device';
    }
}
