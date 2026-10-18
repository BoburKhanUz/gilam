<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\CompleteTwoFactorLogin;
use App\Actions\Auth\TwoFactorAuthentication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\TwoFactorChallengeRequest;
use App\Http\Requests\Api\V1\Auth\TwoFactorRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\AuthPayload;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Super Admin two-factor authentication (Phase 16b, decision Q10).
 * Endpoint reference: docs/api/v1/auth.md and docs/api/openapi.yaml.
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorAuthentication $twoFactor) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(['two_factor' => $this->twoFactor->status($request->user())]);
    }

    public function store(TwoFactorRequest $request): JsonResponse
    {
        return ApiResponse::success(['setup' => $this->twoFactor->begin($request->user())], 'Add the key to your authenticator app, then confirm with its first code.');
    }

    public function confirm(TwoFactorRequest $request): JsonResponse
    {
        $codes = $this->twoFactor->confirm($request->user(), $request->string('code')->toString(), $this->currentTokenId($request), $request->ip());

        return ApiResponse::success(['recovery_codes' => $codes], 'Two-factor authentication is on. Other sessions have been signed out.');
    }

    public function recoveryCodes(TwoFactorRequest $request): JsonResponse
    {
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user(), $request->string('code')->toString(), $request->ip());

        return ApiResponse::success(['recovery_codes' => $codes], 'New recovery codes; the old ones no longer work.');
    }

    public function disable(TwoFactorRequest $request): JsonResponse
    {
        $this->twoFactor->disable($request->user(), $request->input('code'), $request->input('recovery_code'), $this->currentTokenId($request), $request->ip());

        return ApiResponse::success(message: 'Two-factor authentication is off. Other sessions have been signed out.');
    }

    public function challenge(TwoFactorChallengeRequest $request, CompleteTwoFactorLogin $complete): JsonResponse
    {
        ['user' => $user, 'token' => $token] = $complete->handle(
            $request->string('challenge')->toString(),
            $request->input('code'),
            $request->input('recovery_code'),
            $request->ip(),
        );

        return ApiResponse::success(AuthPayload::of($user, $token), 'Login successful.');
    }

    private function currentTokenId(Request $request): ?int
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken ? (int) $token->getKey() : null;
    }
}
