<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\SmsLogins;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\ValidatesOpenApi;
use Tests\TestCase;

/** Customer sign-in with a code sent by SMS (docs/architecture/SMS_LOGIN.md). */
class SmsLoginTest extends TestCase
{
    use RefreshDatabase, ValidatesOpenApi;

    private const START = '/api/v1/auth/sms/start';

    private const VERIFY = '/api/v1/auth/sms/verify';

    private const PHONE = '+998901112233';

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.sms' => ['driver' => 'eskiz', 'eskiz' => ['email' => 'owner@example.uz', 'password' => 'eskiz-secret', 'from' => '4546']]]);
        Http::preventStrayRequests();
    }

    private function eskizWorks(): void
    {
        Http::fake([
            'notify.eskiz.uz/api/auth/login' => Http::response(['message' => 'token_generated', 'data' => ['token' => 'eskiz-token']]),
            'notify.eskiz.uz/api/message/sms/send' => Http::response(['id' => 'x', 'status' => 'waiting', 'message' => 'Waiting for SMS provider']),
        ]);
    }

    private function start(string $phone = self::PHONE, string $locale = 'uz'): TestResponse
    {
        $response = $this->postJson(self::START, ['phone' => $phone, 'locale' => $locale, 'device_name' => 'Pixel 8']);
        $this->assertMatchesOpenApi($response, 'POST', self::START);

        return $response;
    }

    /** @return list<array<string, string>> the messages Eskiz was asked to send */
    private function messages(): array
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/message/sms/send'))->map(fn (array $pair) => $pair[0]->data())->values()->all();
    }

    /** @return array{0: string, 1: string} the app's secret and the code in the last message */
    private function withCode(string $phone = self::PHONE, string $locale = 'uz'): array
    {
        $login = $this->assertApiSuccess($this->start($phone, $locale), 201)['sms_login'];
        $this->assertMatchesRegularExpression('/\b\d{6}\b/', $text = last($this->messages())['message']);
        preg_match('/\b\d{6}\b/', $text, $code);

        return [$login['request'], $code[0]];
    }

    private function verify(string $request, string $code): TestResponse
    {
        $response = $this->postJson(self::VERIFY, ['request' => $request, 'code' => $code]);
        $this->assertMatchesOpenApi($response, 'POST', self::VERIFY);

        return $response;
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '000001' : '000000';
    }

    public function test_a_new_customer_signs_in_with_the_code_and_then_says_their_name(): void
    {
        $this->eskizWorks();
        $response = $this->start('+998 90 111-22-33', 'ru');
        $login = $this->assertApiSuccess($response, 201)['sms_login'];
        $this->assertSame(SmsLogins::RESEND_SECONDS, $login['resend_in']);
        $this->assertDatabaseCount('users', 0);

        $message = $this->messages()[0];
        $this->assertSame(['998901112233', '4546'], [$message['mobile_phone'], $message['from']]);
        $this->assertStringContainsString('код', $message['message']);
        Http::assertSent(fn (Request $r) => ! str_ends_with($r->url(), '/send') || $r->hasHeader('Authorization', 'Bearer eskiz-token'));
        preg_match('/\d{6}/', $message['message'], $code);
        $this->assertStringNotContainsString($code[0], $response->getContent());

        $data = $this->assertApiSuccess($this->verify($login['request'], substr($code[0], 0, 3).' '.substr($code[0], 3)));
        $this->assertTrue($data['new_account']);

        $user = User::sole();
        $this->assertSame([self::PHONE, 'Клиент', UserRole::CUSTOMER, UserStatus::ACTIVE, null], [$user->phone, $user->name, $user->role, $user->status, $user->password]);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame(['ru', 'Pixel 8'], [$user->customerProfile->preferred_locale, $user->tokens()->sole()->name]);

        $this->withToken($data['token']['access_token'])->patchJson('/api/v1/customer/profile', ['name' => 'Dilnoza'])->assertOk()->assertJsonPath('data.profile.name', 'Dilnoza');
    }

    public function test_an_existing_customer_gets_the_same_account(): void
    {
        $this->eskizWorks();
        $user = User::factory()->create(['phone' => self::PHONE, 'name' => 'Old Name', 'phone_verified_at' => now()->subDay()]);
        $user->customerProfile()->create();

        $data = $this->assertApiSuccess($this->verify(...$this->withCode()));
        $this->assertSame([$user->id, 'Old Name', false], [$data['user']['id'], $data['user']['name'], $data['new_account']]);
    }

    public function test_the_owner_of_a_phone_takes_over_an_account_made_without_proving_it(): void
    {
        $this->eskizWorks();
        $user = User::factory()->create(['phone' => self::PHONE, 'password' => 'secret123', 'phone_verified_at' => null]);
        $user->customerProfile()->create();
        $stranger = $this->tokenFor($user);

        $this->assertApiSuccess($this->verify(...$this->withCode()));
        $this->withToken($stranger)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertNull($user->fresh()->password);
    }

    public function test_staff_admin_and_suspended_accounts_are_refused_only_after_the_code(): void
    {
        $this->eskizWorks();
        foreach ([[UserRole::FACTORY_OWNER, UserStatus::ACTIVE, 'staff_account'], [UserRole::EMPLOYEE, UserStatus::ACTIVE, 'staff_account'],
            [UserRole::SUPER_ADMIN, UserStatus::ACTIVE, 'admin_account'], [UserRole::CUSTOMER, UserStatus::SUSPENDED, null]] as $i => [$role, $status, $code]) {
            $user = User::factory()->create(['phone' => "+99890222000{$i}"]);
            $user->forceFill(['role' => $role, 'status' => $status])->save();

            $response = $this->assertApiError($this->verify(...$this->withCode($user->phone)), 403);
            $this->assertSame($code, $response->json('code'));
            $this->assertSame(0, $user->tokens()->count());
        }
    }

    public function test_wrong_codes_are_limited_and_a_code_works_once(): void
    {
        $this->eskizWorks();
        [$request, $code] = $this->withCode();
        $this->assertApiError($this->verify($request, $this->wrong($code)), 422)->assertJsonValidationErrors('code', 'errors');
        $this->assertApiError($this->verify(str_repeat('a', 64), $code), 401)->assertJsonPath('code', 'sms_login_expired');
        $this->assertApiSuccess($this->verify($request, $code));
        $this->assertApiError($this->verify($request, $code), 401);

        [$request, $code] = $this->withCode('+998901112244');
        for ($i = 1; $i < SmsLogins::MAX_ATTEMPTS; $i++) {
            $this->assertApiError($this->verify($request, $this->wrong($code)), 422);
        }
        $this->assertApiError($this->verify($request, $this->wrong($code)), 401)->assertJsonPath('code', 'sms_login_expired');
        $this->assertApiError($this->verify($request, $code), 401);
    }

    public function test_a_code_expires(): void
    {
        $this->eskizWorks();
        [$request, $code] = $this->withCode();
        $this->travel(SmsLogins::CODE_TTL_SECONDS + 1)->seconds();
        $this->assertApiError($this->verify($request, $code), 422);
    }

    public function test_messages_to_one_phone_are_spaced_and_limited(): void
    {
        $this->eskizWorks();
        $this->start()->assertCreated();
        $early = $this->assertApiError($this->start(), 429);
        $this->assertEqualsWithDelta(SmsLogins::RESEND_SECONDS, (int) $early->headers->get('Retry-After'), 2);
        $this->start('+998901112244')->assertCreated();

        for ($i = 1; $i < SmsLogins::MAX_MESSAGES; $i++) {
            $this->travel(SmsLogins::RESEND_SECONDS + 1)->seconds();
            $this->start()->assertCreated();
        }
        $this->travel(SmsLogins::RESEND_SECONDS + 1)->seconds();
        $this->assertGreaterThan(SmsLogins::RESEND_SECONDS, (int) $this->assertApiError($this->start(), 429)->headers->get('Retry-After'));
        $this->assertCount(SmsLogins::MAX_MESSAGES + 1, $this->messages());

        $this->travel(SmsLogins::MESSAGE_WINDOW_SECONDS)->seconds();
        $this->start()->assertCreated();
    }

    public function test_only_uzbek_numbers_get_a_message(): void
    {
        $this->eskizWorks();
        foreach (['', '901112233', '+79161234567', '+99890111223', '+9989011122334', "+998901112233\n+79161234567"] as $phone) {
            $this->assertApiError($this->start($phone), 422)->assertJsonValidationErrors('phone', 'errors');
        }
        Http::assertNothingSent();
    }

    public function test_starting_is_limited_per_address(): void
    {
        $this->eskizWorks();
        for ($i = 0; $i < 10; $i++) {
            $this->start("+99890333000{$i}")->assertCreated();
        }
        $this->assertApiError($this->start('+998903330010'), 429);
    }

    public function test_a_message_that_was_not_taken_can_be_tried_again_at_once_and_reveals_nothing(): void
    {
        Exceptions::fake();
        Http::fake([
            '*/auth/login' => Http::response(['data' => ['token' => 'eskiz-token']]),
            '*/message/sms/send' => Http::sequence()->push(['status' => 'error', 'message' => 'template not approved'], 400)->push(['status' => 'waiting']),
        ]);

        $this->assertApiError($this->start(), 503)->assertJsonPath('code', 'sms_login_unavailable');
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Eskiz refused a message: HTTP 400.');
        $this->start()->assertCreated();
    }

    public function test_the_provider_token_is_kept_encrypted_and_renewed_when_it_is_refused(): void
    {
        Http::fake([
            '*/auth/login' => Http::sequence()->push(['data' => ['token' => 'first']])->push(['data' => ['token' => 'second']]),
            '*/message/sms/send' => Http::sequence()->push(['status' => 'waiting'])->push(['message' => 'Expired'], 401)->push(['status' => 'waiting']),
        ]);

        $this->start()->assertCreated();
        $this->assertNotSame('first', Cache::get('sms:eskiz-token'));
        $this->start('+998901112244')->assertCreated();
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/auth/login')));
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer second'));
    }

    public function test_without_a_provider_and_with_the_log_driver_in_production_the_sign_in_is_unavailable(): void
    {
        foreach ([null, '', 'eskiz', 'other'] as $driver) {
            config(['platform.sms' => ['driver' => $driver, 'eskiz' => ['email' => 'a@b.uz', 'password' => '', 'from' => '4546']]]);
            $this->assertApiError($this->start(), 503)->assertJsonPath('code', 'sms_login_unavailable');
        }

        config(['platform.sms.driver' => 'log']);
        $this->start()->assertCreated();
        $this->app['env'] = 'production';
        $this->assertApiError($this->start('+998901112244'), 503);
        Http::assertNothingSent();
    }

    public function test_each_text_fits_one_message(): void
    {
        $uz = __('sms_login.code', ['code' => '123456'], 'uz');
        $this->assertMatchesRegularExpression('/^[\x20-\x7E]{1,160}$/', $uz);
        $this->assertLessThanOrEqual(70, mb_strlen(__('sms_login.code', ['code' => '123456'], 'ru')));
    }
}
