<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\TwoFactorAuthentication;
use App\Actions\Auth\TwoFactorChallenges;
use App\Enums\UserStatus;
use App\Events\Auth\TwoFactorRecoveryCodeUsed;
use App\Events\Auth\UserLoggedIn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;
use Tests\Concerns\UsesTwoFactor;
use Tests\Concerns\ValidatesOpenApi;
use Tests\TestCase;

/**
 * Phase 16b (Q10): with two-factor authentication on, a Super Admin signs in
 * in two steps — the password gives a challenge, a code gives the token.
 */
class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase, UsesTwoFactor, ValidatesOpenApi;

    private const LOGIN = '/api/v1/auth/login';

    private const CHALLENGE = '/api/v1/auth/two-factor/challenge';

    private const EMAIL = 'boss@example.uz';

    private const PASSWORD = 'Str0ngPass!';

    private User $admin;

    /** @var list<string> */
    private array $recoveryCodes;

    private int $ip = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeInsideAStep();
        $this->admin = User::factory()->superAdmin()->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->recoveryCodes = $this->enableTwoFactor($this->admin);
    }

    /** Each request from a new address, so only the per-account limits can apply. */
    private function fromNewIp(): static
    {
        $this->ip++;

        return $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$this->ip}"]);
    }

    private function login(string $password = self::PASSWORD): TestResponse
    {
        return $this->fromNewIp()->postJson(self::LOGIN, ['login' => self::EMAIL, 'password' => $password, 'device_name' => 'Chrome on Mac']);
    }

    private function challenge(): string
    {
        return $this->assertApiSuccess($this->login(), 202)['two_factor']['challenge'];
    }

    /** @param  array<string, string>  $proof */
    private function complete(string $challenge, array $proof): TestResponse
    {
        return $this->fromNewIp()->postJson(self::CHALLENGE, ['challenge' => $challenge, ...$proof]);
    }

    private function assertChallengeInvalid(TestResponse $response): void
    {
        $this->assertMatchesOpenApi($this->assertApiError($response, 401), 'POST', self::CHALLENGE)
            ->assertJsonPath('code', 'two_factor_challenge_invalid');
    }

    public function test_the_password_alone_gives_a_challenge_and_no_token(): void
    {
        Event::fake([UserLoggedIn::class]);

        $response = $this->assertMatchesOpenApi($this->login(), 'POST', self::LOGIN);

        $data = $this->assertApiSuccess($response, 202);
        $this->assertSame(['two_factor'], array_keys($data));
        $this->assertSame(64, strlen($data['two_factor']['challenge']));
        $this->assertSame(now()->addMinutes(5)->toIso8601String(), $data['two_factor']['expires_at']);
        $this->assertSame(0, $this->admin->tokens()->count());
        $this->assertNull($this->admin->fresh()->last_login_at);
        Event::assertNotDispatched(UserLoggedIn::class);
        $this->assertApiError($this->login('wrong-pass1'), 401);
    }

    public function test_the_code_completes_the_sign_in_with_a_token_for_the_device_named_at_login(): void
    {
        $challenge = $this->challenge();

        $response = $this->assertMatchesOpenApi($this->complete($challenge, ['code' => $this->totp($this->admin)]), 'POST', self::CHALLENGE);

        $data = $this->assertApiSuccess($response);
        $this->assertSame($this->admin->id, $data['user']['id']);
        $this->assertSame('Chrome on Mac', $this->admin->tokens()->sole()->name);
        $this->assertSame(now()->addMinutes(480)->toIso8601String(), $data['token']['expires_at'], 'the Super Admin token lifetime');
        $this->assertEquals(now(), $this->admin->fresh()->last_login_at);
        $this->withToken($data['token']['access_token'])->getJson('/api/v1/admin/permissions')->assertOk();
        $this->forgetAuthenticatedUser();
        $this->assertChallengeInvalid($this->complete($challenge, ['code' => $this->totp($this->admin, 1)]));
    }

    public function test_each_code_works_once(): void
    {
        $code = $this->totp($this->admin);
        $this->assertApiSuccess($this->complete($this->challenge(), ['code' => $code]));

        $second = $this->challenge();
        $replay = $this->complete($second, ['code' => $code]);
        $this->assertMatchesOpenApi($this->assertApiError($replay, 422), 'POST', self::CHALLENGE);
        $this->assertSame(['code'], array_keys($replay->json('errors')));
        $this->assertApiError($this->complete($second, ['code' => $this->totp($this->admin, -1)]), 422);

        $this->assertApiSuccess($this->complete($second, ['code' => $this->totp($this->admin, 1)]));
    }

    public function test_two_requests_with_one_code_succeed_once_even_when_both_read_the_account_first(): void
    {
        $code = $this->totp($this->admin);
        // Both copies were read before either request recorded the step.
        $first = User::query()->findOrFail($this->admin->id);
        $second = User::query()->findOrFail($this->admin->id);
        $twoFactor = $this->app->make(TwoFactorAuthentication::class);

        $this->assertSame(TwoFactorAuthentication::TOTP, $twoFactor->accept($first, $code, null, null));
        $this->assertNull($twoFactor->accept($second, $code, null, null));
        $this->assertSame(intdiv(now()->getTimestamp(), 30), $this->admin->fresh()->two_factor_last_used_step);
    }

    public function test_codes_one_step_either_side_are_accepted_and_two_steps_are_not(): void
    {
        $challenge = $this->challenge();
        $this->assertApiError($this->complete($challenge, ['code' => $this->totp($this->admin, -2)]), 422);
        $this->assertApiError($this->complete($challenge, ['code' => $this->totp($this->admin, 2)]), 422);

        $this->assertApiSuccess($this->complete($challenge, ['code' => $this->totp($this->admin, -1)]));
        $this->assertApiSuccess($this->complete($this->challenge(), ['code' => $this->totp($this->admin, 1)]));
    }

    public function test_a_challenge_survives_wrong_codes_until_its_five_attempts_are_spent(): void
    {
        $attacker = $this->challenge();
        for ($i = 0; $i < 4; $i++) {
            $this->assertApiError($this->complete($attacker, ['code' => $this->wrongCode($this->admin)]), 422);
        }
        // The owner signs in meanwhile: the account's count starts again, the challenge's does not.
        $this->assertApiSuccess($this->complete($this->challenge(), ['code' => $this->totp($this->admin)]));
        $this->assertSame(0, RateLimiter::attempts(TwoFactorAuthentication::failuresKey($this->admin)));

        $this->assertApiError($this->complete($attacker, ['code' => $this->wrongCode($this->admin)]), 422);

        $this->assertChallengeInvalid($this->complete($attacker, ['code' => $this->totp($this->admin, 1)]));
        $this->assertSame(1, $this->admin->tokens()->count());
    }

    public function test_five_wrong_codes_lock_the_second_factor_from_any_address_and_warn_once(): void
    {
        config(['ops.alerts.telegram_bot_token' => '123456:test-token', 'ops.alerts.telegram_chat_id' => '-1001', 'ops.alerts.store' => 'array']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $other = User::factory()->superAdmin()->create(['email' => 'deputy@example.uz', 'password' => self::PASSWORD]);
        $this->enableTwoFactor($other);
        $open = $this->challenge();

        for ($i = 0; $i < TwoFactorAuthentication::MAX_FAILURES; $i++) {
            $this->assertApiError($this->complete($this->challenge(), ['code' => $this->wrongCode($this->admin)]), 422);
        }

        $locked = $this->assertMatchesOpenApi($this->assertApiError($this->complete($open, ['code' => $this->totp($this->admin)]), 429), 'POST', self::CHALLENGE);
        $this->assertGreaterThan(890, (int) $locked->headers->get('Retry-After'));
        $this->assertMatchesOpenApi($this->assertApiError($this->login(), 429), 'POST', self::LOGIN);
        $this->assertApiError($this->login(), 429);
        $this->assertSame(0, $this->admin->tokens()->count());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request['text'], "Super Admin #{$this->admin->id}: 5 wrong two-factor codes")
            && ! str_contains($request['text'], self::EMAIL));

        // Another account is unaffected.
        $theirs = $this->fromNewIp()->postJson(self::LOGIN, ['login' => 'deputy@example.uz', 'password' => self::PASSWORD]);
        $this->assertApiSuccess($this->complete($this->assertApiSuccess($theirs, 202)['two_factor']['challenge'], ['code' => $this->totp($other)]));

        $this->travel(TwoFactorAuthentication::FAILURE_WINDOW_SECONDS + 1)->seconds();
        $this->assertApiSuccess($this->complete($this->challenge(), ['code' => $this->totp($this->admin)]));
    }

    public function test_the_limit_values_are_the_approved_ones(): void
    {
        $this->assertSame([5, 900], [TwoFactorAuthentication::MAX_FAILURES, TwoFactorAuthentication::FAILURE_WINDOW_SECONDS]);
        $this->assertSame([300, 5], [TwoFactorChallenges::TTL_SECONDS, TwoFactorChallenges::MAX_ATTEMPTS]);
    }

    public function test_a_challenge_lasts_five_minutes(): void
    {
        $inTime = $this->challenge();
        $this->travel(TwoFactorChallenges::TTL_SECONDS - 1)->seconds();
        $this->assertApiSuccess($this->complete($inTime, ['code' => $this->totp($this->admin)]));

        $late = $this->challenge();
        $this->travel(TwoFactorChallenges::TTL_SECONDS + 1)->seconds();
        $this->assertChallengeInvalid($this->complete($late, ['code' => $this->totp($this->admin)]));
    }

    public function test_unknown_challenges_are_refused_and_count_toward_nothing(): void
    {
        $this->assertChallengeInvalid($this->complete(Str::random(64), ['code' => $this->wrongCode($this->admin)]));
        $this->assertChallengeInvalid($this->complete(strtoupper($this->challenge()), ['code' => $this->totp($this->admin)]));

        $this->assertSame(0, RateLimiter::attempts(TwoFactorAuthentication::failuresKey($this->admin)));
        $this->assertNull($this->admin->fresh()->two_factor_last_used_step, 'no code was spent');
    }

    public function test_a_change_to_the_account_after_the_password_step_ends_the_challenge(): void
    {
        $changes = [
            'suspended' => fn (User $user) => $user->forceFill(['status' => UserStatus::SUSPENDED])->save(),
            'two-factor turned off' => fn (User $user) => $this->app->make(TwoFactorAuthentication::class)->disableFromConsole($user),
            'password changed' => fn (User $user) => $user->forceFill(['password' => 'N3wPassword!'])->save(),
        ];

        foreach ($changes as $apply) {
            $challenge = $this->challenge();
            $apply($this->admin->fresh());
            $this->assertChallengeInvalid($this->complete($challenge, ['code' => $this->totp($this->admin)]));

            $this->admin->fresh()->forceFill(['status' => UserStatus::ACTIVE, 'password' => self::PASSWORD])->save();
            if (! $this->admin->fresh()->hasTwoFactorEnabled()) {
                $this->enableTwoFactor($this->admin->fresh());
            }
        }
        $this->assertSame(0, $this->admin->tokens()->count());
        $this->assertApiSuccess($this->complete($this->challenge(), ['code' => $this->totp($this->admin)]), 200);
    }

    public function test_a_recovery_code_signs_in_once_however_it_is_typed(): void
    {
        Event::fake([TwoFactorRecoveryCodeUsed::class]);
        $code = $this->recoveryCodes[3];

        $typed = strtolower(str_replace('-', ' ', $code));
        $this->assertApiSuccess($this->assertMatchesOpenApi($this->complete($this->challenge(), ['recovery_code' => $typed]), 'POST', self::CHALLENGE));

        Event::assertDispatched(TwoFactorRecoveryCodeUsed::class, fn (TwoFactorRecoveryCodeUsed $event) => $event->left === 9);
        $again = $this->assertApiError($this->complete($this->challenge(), ['recovery_code' => $code]), 422);
        $this->assertSame(['recovery_code'], array_keys($again->json('errors')));
        $this->assertApiSuccess($this->complete($this->challenge(), ['recovery_code' => $this->recoveryCodes[4]]));
        $this->assertSame(8, $this->app->make(TwoFactorAuthentication::class)->recoveryCodesLeft($this->admin));
    }

    public function test_the_challenge_and_a_proof_are_required(): void
    {
        $missing = $this->assertApiError($this->fromNewIp()->postJson(self::CHALLENGE, []), 422);
        $this->assertEqualsCanonicalizing(['challenge', 'code', 'recovery_code'], array_keys($missing->json('errors')));
        $this->assertMatchesOpenApi($missing, 'POST', self::CHALLENGE);

        $this->assertApiError($this->complete($this->challenge(), ['code' => str_repeat('1', 17)]), 422);
        $this->assertSame(0, RateLimiter::attempts(TwoFactorAuthentication::failuresKey($this->admin)), 'invalid input is not a guess');
    }

    public function test_accounts_without_two_factor_still_sign_in_with_the_password(): void
    {
        $pending = User::factory()->superAdmin()->create(['email' => 'new@example.uz', 'password' => self::PASSWORD]);
        $this->app->make(TwoFactorAuthentication::class)->begin($pending);
        $customer = User::factory()->customer()->create(['email' => 'mijoz@example.uz', 'password' => self::PASSWORD]);

        foreach ([$pending, $customer] as $user) {
            $response = $this->fromNewIp()->postJson(self::LOGIN, ['login' => $user->email, 'password' => self::PASSWORD]);
            $this->assertArrayHasKey('token', $this->assertApiSuccess($response), 'a key waiting for its first code changes nothing');
        }
    }

    public function test_the_security_log_records_every_step_without_codes_or_secrets(): void
    {
        $handler = new TestHandler;
        Log::channel('security')->getLogger()->setHandlers([$handler]);

        $challenge = $this->challenge();
        $wrong = $this->wrongCode($this->admin);
        $this->complete($challenge, ['code' => $wrong]);
        $right = $this->totp($this->admin);
        $token = $this->complete($challenge, ['code' => $right])->json('data.token.access_token');
        $second = $this->challenge();
        $this->complete($second, ['recovery_code' => $this->recoveryCodes[0]]);

        $this->assertSame([
            'auth.two_factor.challenged', 'auth.two_factor.failed', 'auth.login.succeeded',
            'auth.two_factor.challenged', 'auth.two_factor.recovery_code_used', 'auth.login.succeeded',
        ], array_map(fn ($record) => $record->message, $handler->getRecords()));
        $this->assertSame(['user_id' => $this->admin->id, 'reason' => 'invalid_code', 'ip' => '203.0.113.2'], $handler->getRecords()[1]->context);

        $logged = json_encode(array_map(fn ($record) => [$record->message, $record->context], $handler->getRecords()));
        $secrets = [$this->admin->fresh()->two_factor_secret, $challenge, $second, $wrong, $right, $this->recoveryCodes[0],
            str_replace('-', '', $this->recoveryCodes[0]), self::PASSWORD, self::EMAIL, explode('|', (string) $token)[1]];
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }
}
