<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notifications\RegisterDeviceRequest;
use App\Http\Requests\Api\V1\Notifications\RemoveDeviceRequest;
use App\Http\Responses\ApiResponse;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * FCM tokens of the caller's sessions (Phase 13, D17). The token is bound to
 * the user and the current Sanctum session: signing out, a password change
 * or a suspension ends the session and removes the device. A token already
 * registered by another account moves to the caller (a shared phone) — it is
 * never shared. The token value is never returned.
 */
class DeviceController extends Controller
{
    public function store(RegisterDeviceRequest $request): JsonResponse
    {
        $user = $request->user();
        $session = $user->currentAccessToken();
        $sessionId = $session instanceof PersonalAccessToken ? $session->getKey() : null;

        $token = $request->validated('token');
        $device = DeviceToken::query()->where('token', $token)->first() ?? (new DeviceToken)->forceFill(['token' => $token]);
        $created = ! $device->exists;
        $device->forceFill([
            'user_id' => $user->id,
            'personal_access_token_id' => $sessionId,
            'platform' => $request->validated('platform'),
            'locale' => $request->validated('locale'),
            'last_used_at' => now(),
        ])->save();

        // One device per session: a rotated FCM token replaces the previous one.
        if ($sessionId !== null) {
            DeviceToken::query()->where('personal_access_token_id', $sessionId)->whereKeyNot($device->id)->delete();
        }

        return ApiResponse::success(['device' => [
            'id' => $device->id,
            'platform' => $device->platform,
            'locale' => $device->locale,
            'last_used_at' => $device->last_used_at?->toIso8601String(),
        ]], $created ? 'Device registered.' : 'Device updated.', $created ? 201 : 200);
    }

    public function destroy(RemoveDeviceRequest $request): JsonResponse
    {
        // Only the caller's own token; anything else is silently a no-op.
        DeviceToken::query()->where('user_id', $request->user()->id)->where('token', $request->validated('token'))->delete();

        return ApiResponse::success(message: 'Device removed.');
    }
}
