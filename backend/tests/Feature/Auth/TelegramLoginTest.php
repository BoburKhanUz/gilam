<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\TelegramLogins;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\Auth\UserLoggedIn;
use App\Events\Auth\UserRegistered;
use App\Http\Requests\Api\V1\Auth\TelegramWebhookRequest;
use App\Models\User;
use App\Support\Telegram\TelegramBotApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ValidatesOpenApi;
use Tests\TestCase;

/** Customer sign-in with a code from the Telegram bot (docs/architecture/TELEGRAM_LOGIN.md). */
class TelegramLoginTest extends TestCase
{
    use RefreshDatabase, ValidatesOpenApi;

    private const START = '/api/v1/auth/telegram/start';

    private const VERIFY = '/api/v1/auth/telegram/verify';

    private const WEBHOOK = '/api/v1/auth/telegram/webhook';

    private const CHAT = 700100;

    private const PHONE = '+998901112233';

    private int $updateId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.auth.telegram' => ['bot_token' => '123:test-token', 'bot_username' => '@test_login_bot']]);
        Http::preventStrayRequests();
    }

    /** @return array{request: string, bot_url: string, expires_at: string} */
    private function start(string $locale = 'uz'): array
    {
        $response = $this->postJson(self::START, ['locale' => $locale, 'device_name' => 'Pixel 8']);
        $this->assertMatchesOpenApi($response, 'POST', self::START);

        return $this->assertApiSuccess($response, 201)['telegram_login'];
    }

    private function startToken(array $login): string
    {
        return substr($login['bot_url'], strlen('https://t.me/test_login_bot?start='));
    }

    /** @param  array<string, mixed>  $message */
    private function telegram(array $message, int $chat = self::CHAT, array $overrides = []): TestResponse
    {
        return $this->postJson(self::WEBHOOK, ['update_id' => ++$this->updateId, 'message' => array_replace_recursive([
            'message_id' => $this->updateId,
            'from' => ['id' => $chat, 'is_bot' => false, 'first_name' => 'Dilnoza', 'language_code' => 'uz'],
            'chat' => ['id' => $chat, 'type' => 'private'],
            ...$message,
        ], $overrides)], [TelegramWebhookRequest::SECRET_HEADER => TelegramBotApi::webhookSecret()]);
    }

    private function press(array $login, int $chat = self::CHAT): TestResponse
    {
        return $this->telegram(['text' => '/start '.$this->startToken($login)], $chat);
    }

    private function sharePhone(string $phone = '998901112233', int $chat = self::CHAT, array $contact = []): TestResponse
    {
        return $this->telegram(['contact' => ['phone_number' => $phone, 'first_name' => 'Dilnoza', 'last_name' => 'Karimova', 'user_id' => $chat, ...$contact]], $chat);
    }

    private function codeIn(TestResponse $response): string
    {
        $response->assertOk()->assertJsonPath('method', 'sendMessage');
        $code = $response->json('reply_markup.inline_keyboard.0.0.copy_text.text');
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', (string) $code);
        $this->assertStringContainsString("<code>{$code}</code>", $response->json('text'));

        return $code;
    }

    /** @return array{0: array<string, string>, 1: string} the sign-in and its code */
    private function withCode(string $phone = '998901112233', int $chat = self::CHAT): array
    {
        $login = $this->start();
        $this->press($login, $chat);

        return [$login, $this->codeIn($this->sharePhone($phone, $chat))];
    }

    private function verify(array $login, string $code): TestResponse
    {
        return $this->postJson(self::VERIFY, ['request' => $login['request'], 'code' => $code]);
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '000001' : '000000';
    }

    private function assertExpired(TestResponse $response): void
    {
        $this->assertApiError($response, 401)->assertJsonPath('code', 'telegram_login_expired');
    }

    public function test_a_new_customer_signs_in_with_the_code_from_the_bot(): void
    {
        Event::fake([UserRegistered::class, UserLoggedIn::class]);
        $login = $this->start('ru');

        $asked = $this->press($login)->assertOk()->assertJsonPath('method', 'sendMessage')->assertJsonPath('chat_id', self::CHAT);
        $this->assertMatchesOpenApi($asked, 'POST', self::WEBHOOK);
        $this->assertTrue($asked->json('reply_markup.keyboard.0.0.request_contact'));
        $this->assertStringContainsString('номер', $asked->json('text'), 'the bot speaks the app\'s language');

        $answer = $this->sharePhone();
        $this->assertMatchesOpenApi($answer, 'POST', self::WEBHOOK);
        $code = $this->codeIn($answer);
        $this->assertDatabaseCount('users', 0);

        $response = $this->verify($login, substr($code, 0, 3).' '.substr($code, 3));
        $this->assertMatchesOpenApi($response, 'POST', self::VERIFY);
        $data = $this->assertApiSuccess($response);

        $user = User::sole();
        $this->assertSame([self::PHONE, 'Dilnoza Karimova', UserRole::CUSTOMER, UserStatus::ACTIVE, null],
            [$user->phone, $user->name, $user->role, $user->status, $user->password]);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame('ru', $user->customerProfile->preferred_locale);
        $this->assertSame('Pixel 8', $user->tokens()->sole()->name);
        Event::assertDispatched(UserRegistered::class);
        Event::assertDispatched(UserLoggedIn::class);

        $profile = $this->withToken($data['token']['access_token'])->getJson('/api/v1/customer/profile')->assertOk();
        $profile->assertJsonPath('data.profile.has_password', false)->assertJsonPath('data.profile.verification.phone_verified', true);
    }

    public function test_an_existing_customer_gets_the_same_account_and_keeps_name_password_and_sessions(): void
    {
        $user = User::factory()->create(['phone' => self::PHONE, 'name' => 'Old Name', 'password' => 'secret123', 'phone_verified_at' => now()->subDay()]);
        $user->customerProfile()->create();
        $this->tokenFor($user);

        [$login, $code] = $this->withCode();
        $data = $this->assertApiSuccess($this->verify($login, $code));

        $this->assertSame([$user->id, 'Old Name'], [$data['user']['id'], $data['user']['name']]);
        $this->assertSame(2, $user->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['login' => self::PHONE, 'password' => 'secret123'])->assertOk();
    }

    public function test_an_account_made_without_proving_the_phone_is_taken_over_by_its_owner(): void
    {
        $user = User::factory()->create(['phone' => self::PHONE, 'password' => 'secret123', 'phone_verified_at' => null]);
        $user->customerProfile()->create();
        $stranger = $this->tokenFor($user);

        [$login, $code] = $this->withCode();
        $this->assertSame($user->id, $this->assertApiSuccess($this->verify($login, $code))['user']['id']);

        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->withToken($stranger)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withoutToken()->postJson('/api/v1/auth/login', ['login' => self::PHONE, 'password' => 'secret123'])->assertUnauthorized();
        $this->withoutToken()->postJson('/api/v1/auth/login', ['login' => self::PHONE, 'password' => ''])->assertUnprocessable();
    }

    public function test_staff_admin_and_suspended_accounts_are_refused_and_left_unchanged(): void
    {
        foreach ([[UserRole::FACTORY_OWNER, 'staff_account'], [UserRole::EMPLOYEE, 'staff_account'], [UserRole::SUPER_ADMIN, 'admin_account']] as $i => [$role, $rule]) {
            $user = User::factory()->create(['phone' => "+99890222000{$i}", 'password' => 'secret123', 'phone_verified_at' => null]);
            $user->forceFill(['role' => $role])->save();
            [$login, $code] = $this->withCode("99890222000{$i}", 500 + $i);

            $this->assertApiError($this->verify($login, $code), 403)->assertJsonPath('code', $rule);
            $this->assertSame(0, $user->tokens()->count());
            $this->assertNull($user->fresh()->phone_verified_at);
            $this->assertNotNull($user->fresh()->password);
        }

        $suspended = User::factory()->create(['phone' => self::PHONE, 'phone_verified_at' => null]);
        $suspended->forceFill(['status' => UserStatus::SUSPENDED])->save();
        [$login, $code] = $this->withCode();
        $this->assertApiError($this->verify($login, $code), 403)->assertJsonPath('message', 'Your account is suspended.');
        $this->assertSame(0, $suspended->tokens()->count());
        $this->assertNotNull($suspended->fresh()->password);
    }

    public function test_a_code_works_once_and_only_for_the_app_that_asked(): void
    {
        [$login, $code] = $this->withCode();
        $other = $this->start();

        $this->assertApiError($this->verify($other, $code), 422)->assertJsonValidationErrors('code', 'errors');
        $this->verify($login, $code)->assertOk();
        $this->assertExpired($this->verify($login, $code));
        $this->assertExpired($this->verify(['request' => 'never-issued'], $code));
        // The token in the bot link is public knowledge; it is not the app's secret.
        $this->assertExpired($this->verify(['request' => $this->startToken($other)], $code));
    }

    public function test_five_wrong_codes_end_the_sign_in(): void
    {
        [$login, $code] = $this->withCode();

        for ($i = 1; $i < TelegramLogins::MAX_ATTEMPTS; $i++) {
            $this->assertApiError($this->verify($login, $this->wrong($code)), 422)->assertJsonValidationErrors('code', 'errors');
        }
        $this->assertExpired($this->verify($login, $this->wrong($code)));
        $this->assertExpired($this->verify($login, $code));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_code_expires_after_five_minutes_and_a_new_one_replaces_it(): void
    {
        [$login, $old] = $this->withCode();
        $this->travel(TelegramLogins::CODE_TTL_SECONDS + 1)->seconds();
        $this->assertApiError($this->verify($login, $old), 422);

        do {
            $new = $this->codeIn($this->sharePhone());
        } while ($new === $old);
        $this->assertApiError($this->verify($login, $old), 422);
        $this->verify($login, $new)->assertOk();
    }

    public function test_an_expired_sign_in_is_refused_by_the_app_and_the_bot(): void
    {
        $login = $this->start();
        $this->travel(TelegramLogins::TTL_SECONDS + 1)->seconds();

        $this->assertExpired($this->verify($login, '123456'));
        $this->assertStringContainsString('eskirgan', $this->press($login)->assertOk()->json('text'));
        $this->assertStringContainsString('eskirgan', $this->sharePhone()->assertOk()->json('text'));
    }

    public function test_only_the_senders_own_number_gets_a_code(): void
    {
        $this->press($this->start());

        foreach ([['user_id' => self::CHAT + 1], ['user_id' => null], ['phone_number' => 'abc'], ['phone_number' => '']] as $contact) {
            $reply = $this->sharePhone(contact: $contact)->assertOk();
            $this->assertStringContainsString('oʻzingizning', $reply->json('text'));
            $this->assertNull($reply->json('reply_markup.inline_keyboard'));
        }
        $this->codeIn($this->sharePhone('+998 90 111-22-33'));
    }

    public function test_one_phone_gets_five_codes_in_fifteen_minutes(): void
    {
        $this->press($this->start());
        for ($i = 0; $i < TelegramLogins::MAX_CODES; $i++) {
            $this->codeIn($this->sharePhone());
        }

        // Also from a new sign-in.
        $this->press($this->start());
        $this->assertStringContainsString('15 daqiqa', $this->sharePhone()->assertOk()->json('text'));
        $this->travel(TelegramLogins::CODE_WINDOW_SECONDS + 1)->seconds();
        $this->press($this->start());
        $this->codeIn($this->sharePhone());
    }

    public function test_the_bot_guides_other_messages_and_ignores_groups(): void
    {
        $this->assertStringContainsString('ilovani oching', $this->telegram(['text' => '/start'])->json('text'));
        $this->assertStringContainsString('приложение', $this->telegram(['text' => 'salom'], overrides: ['from' => ['language_code' => 'ru-RU']])->json('text'));

        $login = $this->start();
        $this->press($login);
        $this->assertTrue($this->telegram(['text' => '/start'])->json('reply_markup.keyboard.0.0.request_contact'));

        $group = $this->telegram(['text' => '/start '.$this->startToken($login)], overrides: ['chat' => ['id' => -5, 'type' => 'group']]);
        $this->assertApiSuccess($group);
        $this->assertMatchesOpenApi($group, 'POST', self::WEBHOOK);
    }

    public function test_an_account_name_is_cleaned_and_never_empty(): void
    {
        foreach ([["  A\u{202E}ziz \n ", null, 'Aziz'], ["\u{200B}", null, 'Mijoz'], [str_repeat('a', 200), 'B', str_repeat('a', 120)]] as $i => [$first, $last, $expected]) {
            $login = $this->start();
            $this->press($login, 800 + $i);
            $code = $this->codeIn($this->sharePhone("99890333000{$i}", 800 + $i, ['first_name' => $first, 'last_name' => $last]));
            $this->assertSame($expected, $this->assertApiSuccess($this->verify($login, $code))['user']['name']);
        }
    }

    public function test_the_webhook_refuses_anyone_but_telegram(): void
    {
        $update = ['update_id' => 1, 'message' => ['text' => '/start', 'from' => ['id' => 1], 'chat' => ['id' => 1, 'type' => 'private']]];

        $this->assertApiError($this->postJson(self::WEBHOOK, $update), 403);
        $this->assertApiError($this->postJson(self::WEBHOOK, $update, [TelegramWebhookRequest::SECRET_HEADER => 'guess']), 403);
        $this->assertApiError($this->postJson(self::WEBHOOK, [], [TelegramWebhookRequest::SECRET_HEADER => TelegramBotApi::webhookSecret()]), 422);

        // Without a bot nothing is accepted, not even the secret of an empty token.
        config(['platform.auth.telegram.bot_token' => '']);
        $this->assertApiError($this->postJson(self::WEBHOOK, $update, [TelegramWebhookRequest::SECRET_HEADER => TelegramBotApi::webhookSecret()]), 403);
    }

    public function test_without_a_configured_bot_the_sign_in_is_unavailable(): void
    {
        foreach (['bot_token', 'bot_username'] as $missing) {
            config(['platform.auth.telegram' => ['bot_token' => '123:x', 'bot_username' => 'a_bot', $missing => null]]);
            $response = $this->postJson(self::START);
            $this->assertApiError($response, 503)->assertJsonPath('code', 'telegram_login_unavailable');
            $this->assertMatchesOpenApi($response, 'POST', self::START);
        }
    }

    public function test_rate_limits_apply_to_the_app_but_not_to_telegram(): void
    {
        for ($i = 0; $i < 70; $i++) {
            $this->telegram(['text' => 'salom'])->assertOk();
        }
        for ($i = 0; $i < 30; $i++) {
            $this->postJson(self::START)->assertCreated();
        }
        $this->assertApiError($this->postJson(self::START), 429);

        $this->app['cache']->store()->flush();
        for ($i = 0; $i < 60; $i++) {
            $this->postJson(self::WEBHOOK, [])->assertForbidden();
        }
        $this->assertApiError($this->postJson(self::WEBHOOK, []), 429);
    }

    public function test_a_customer_without_a_password_can_set_an_email_but_not_change_a_password(): void
    {
        [$login, $code] = $this->withCode();
        $token = $this->assertApiSuccess($this->verify($login, $code))['token']['access_token'];

        $this->withToken($token)->patchJson('/api/v1/customer/profile', ['email' => 'dilnoza@example.com'])->assertOk()->assertJsonPath('data.profile.email', 'dilnoza@example.com');
        $this->assertApiError($this->withToken($token)->postJson('/api/v1/auth/change-password',
            ['current_password' => 'x', 'password' => 'secret123', 'password_confirmation' => 'secret123']), 422)->assertJsonValidationErrors('current_password', 'errors');
    }

    public function test_the_webhook_command_registers_this_server(): void
    {
        Http::fake(['*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'Test_Login_Bot']]), '*/setWebhook' => Http::response(['ok' => true, 'result' => true])]);

        $this->artisan('telegram-login:webhook', ['--url' => 'http://localhost'])->assertFailed();
        Http::assertNothingSent();
        $this->artisan('telegram-login:webhook', ['--url' => 'https://api.example.uz/'])->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/setWebhook') && $r['url'] === 'https://api.example.uz'.self::WEBHOOK
            && $r['secret_token'] === TelegramBotApi::webhookSecret() && $r['allowed_updates'] === ['message']);
    }

    public function test_a_failed_telegram_call_never_prints_the_token(): void
    {
        Http::fake(['*' => Http::failedConnection('cURL error for https://api.telegram.org/bot123:test-token/getMe')]);

        $this->artisan('telegram-login:webhook', ['--url' => 'https://api.example.uz'])
            ->doesntExpectOutputToContain('test-token')->expectsOutputToContain('did not answer')->assertFailed();
    }

    public function test_the_polling_command_answers_waiting_messages_outside_production(): void
    {
        $login = $this->start();
        $person = ['from' => ['id' => self::CHAT], 'chat' => ['id' => self::CHAT, 'type' => 'private']];
        Http::fake([
            '*/deleteWebhook' => Http::response(['ok' => true, 'result' => true]),
            '*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [
                ['update_id' => 41, 'message' => ['text' => '/start '.$this->startToken($login), ...$person]],
                ['update_id' => 42, 'edited_message' => ['text' => 'x', ...$person]],
            ]])->push(['ok' => true, 'result' => []]),
            '*/sendMessage' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->artisan('telegram-login:poll', ['--once' => true])->assertSuccessful();
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === self::CHAT);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/getUpdates') && $r['offset'] === 43);

        $this->app['env'] = 'production';
        $this->artisan('telegram-login:poll', ['--once' => true])->assertFailed();
        Http::assertSentCount(4);
    }
}
