<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\CompleteCodeLogin;
use App\Actions\Auth\SmsLogins;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\StartSmsLoginRequest;
use App\Http\Requests\Api\V1\Auth\VerifyCodeLoginRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\AuthPayload;
use Illuminate\Http\JsonResponse;

/** Customer sign-in with a code sent by SMS (docs/api/v1/auth.md, docs/architecture/SMS_LOGIN.md). */
class SmsLoginController extends Controller
{
    public function start(StartSmsLoginRequest $request, SmsLogins $logins): JsonResponse
    {
        return ApiResponse::success(['sms_login' => $logins->start(
            $request->string('phone')->toString(),
            $request->string('locale')->toString() ?: 'uz',
            $request->string('device_name')->trim()->toString() ?: 'unknown device',
        )], 'The code has been sent.', 201);
    }

    public function verify(VerifyCodeLoginRequest $request, SmsLogins $logins, CompleteCodeLogin $complete): JsonResponse
    {
        ['user' => $user, 'token' => $token, 'created' => $created] = $complete->handle(
            $logins->redeem($request->string('request')->toString(), $request->string('code')->toString()),
            $request->ip(),
        );

        // A new account has no real name yet: the app asks for it.
        return ApiResponse::success([...AuthPayload::of($user, $token), 'new_account' => $created], 'Login successful.');
    }
}
