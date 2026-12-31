<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\CodeLoginRefused;
use App\Actions\Auth\CompleteCodeLogin;
use App\Actions\Auth\TelegramLogins;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\StartTelegramLoginRequest;
use App\Http\Requests\Api\V1\Auth\TelegramWebhookRequest;
use App\Http\Requests\Api\V1\Auth\VerifyCodeLoginRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\AuthPayload;
use App\Support\Telegram\TelegramBotApi;
use App\Support\Telegram\TelegramLoginBot;
use Illuminate\Http\JsonResponse;

/** Customer sign-in with a code from the Telegram bot (docs/api/v1/auth.md, docs/architecture/TELEGRAM_LOGIN.md). */
class TelegramLoginController extends Controller
{
    public function start(StartTelegramLoginRequest $request, TelegramLogins $logins): JsonResponse
    {
        if (! TelegramBotApi::configured()) {
            throw CodeLoginRefused::telegramUnavailable();
        }

        $login = $logins->start(
            $request->string('locale')->toString() ?: 'uz',
            $request->string('device_name')->trim()->toString() ?: 'unknown device',
        );

        return ApiResponse::success(['telegram_login' => [
            'request' => $login['request'],
            'bot_url' => 'https://t.me/'.TelegramBotApi::username().'?start='.$login['start'],
            'expires_at' => $login['expires_at'],
        ]], 'Open the bot to get a code.', 201);
    }

    public function verify(VerifyCodeLoginRequest $request, TelegramLogins $logins, CompleteCodeLogin $complete): JsonResponse
    {
        ['user' => $user, 'token' => $token] = $complete->handle(
            $logins->redeem($request->string('request')->toString(), $request->string('code')->toString()),
            $request->ip(),
        );

        return ApiResponse::success(AuthPayload::of($user, $token), 'Login successful.');
    }

    /** Called by Telegram. The bot's answer travels in the response, as the Bot API allows. */
    public function webhook(TelegramWebhookRequest $request, TelegramLoginBot $bot): JsonResponse
    {
        $reply = $bot->handle($request->all());

        return $reply === null ? ApiResponse::success() : new JsonResponse(['method' => 'sendMessage', ...$reply]);
    }
}
