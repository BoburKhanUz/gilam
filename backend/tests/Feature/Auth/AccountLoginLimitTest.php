<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\AuthenticateUser;
use App\Events\Auth\LoginFailed;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 14, D4 (F4): 10 failed logins for one account within 15 minutes —
 * from any number of IPs — refuse every further attempt for that account
 * with 429 and Retry-After, in addition to the existing per-IP limits.
 */
class AccountLoginLimitTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+998901112233';

    private int $ip = 0;

    /** Each attempt from a new IP, so only the per-account limit can apply. */
    private function attempt(string $login, string $password): TestResponse
    {
        $this->ip++;

        return $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$this->ip}"])
            ->postJson('/api/v1/auth/login', ['login' => $login, 'password' => $password]);
    }

    private function failLogins(int $times, string $login = self::PHONE): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->attempt($login, "wrong-pass{$i}")->assertUnauthorized();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['phone' => self::PHONE, 'email' => 'aziz@example.uz', 'password' => 'secret123']);
    }

    public function test_the_limit_values_are_the_approved_ones(): void
    {
        $this->assertSame(10, AuthenticateUser::MAX_FAILURES);
        $this->assertSame(900, AuthenticateUser::FAILURE_WINDOW_SECONDS);
    }

    public function test_ten_failures_from_different_ips_lock_the_account_even_for_the_right_password(): void
    {
        $this->failLogins(10);

        $response = $this->attempt(self::PHONE, 'secret123');

        $this->assertApiError($response, 429);
        $retryAfter = (int) $response->headers->get('Retry-After');
        $this->assertGreaterThan(890, $retryAfter);
        $this->assertLessThanOrEqual(900, $retryAfter);
        $this->assertSame(0, User::sole()->tokens()->count(), 'no token is issued while locked');
    }

    public function test_nine_failures_still_allow_the_right_password(): void
    {
        $this->failLogins(9);

        $this->attempt(self::PHONE, 'secret123')->assertOk();
    }

    public function test_a_successful_login_clears_the_failures(): void
    {
        $this->failLogins(9);
        $this->attempt(self::PHONE, 'secret123')->assertOk();
        $this->failLogins(9);

        $this->attempt(self::PHONE, 'secret123')->assertOk();
    }

    public function test_the_lock_ends_after_the_window(): void
    {
        $this->failLogins(10);
        $this->assertApiError($this->attempt(self::PHONE, 'secret123'), 429);

        $this->travel(AuthenticateUser::FAILURE_WINDOW_SECONDS + 1)->seconds();

        $this->attempt(self::PHONE, 'secret123')->assertOk();
    }

    public function test_reformatted_phones_count_against_the_same_account(): void
    {
        foreach (['+998901112233', '+998 90 111 22 33', '00998901112233', '+998(90)1112233', '+998-90-111-22-33'] as $login) {
            $this->failLogins(2, $login);
        }

        $this->assertApiError($this->attempt('+998 (90) 111-22-33', 'secret123'), 429);
    }

    public function test_the_limit_is_per_identifier_and_other_accounts_are_unaffected(): void
    {
        User::factory()->create(['phone' => '+998907777777', 'password' => 'secret123']);
        $this->failLogins(10);

        $this->attempt('+998907777777', 'secret123')->assertOk();
        $this->attempt('aziz@example.uz', 'secret123')->assertOk();
    }

    public function test_unknown_accounts_are_locked_the_same_way(): void
    {
        $this->failLogins(10, '+998909999999');

        $unknown = $this->attempt('+998909999999', 'whatever1');
        $this->failLogins(10);
        $known = $this->attempt(self::PHONE, 'whatever1');

        $this->assertApiError($unknown, 429);
        $this->assertApiError($known, 429);
        $this->assertSame($known->json('message'), $unknown->json('message'), 'no enumeration through the lock');
        $this->assertSame('Too many requests. Please try again later.', $known->json('message'), 'the same answer as any other limit');
        $this->assertSame(array_keys($known->json()), array_keys($unknown->json()));
    }

    public function test_locked_attempts_are_logged_and_do_not_extend_the_lock(): void
    {
        Event::fake([LoginFailed::class]);
        $this->failLogins(10);

        for ($i = 0; $i < 5; $i++) {
            $this->assertApiError($this->attempt(self::PHONE, 'wrong-pass'), 429);
        }

        Event::assertDispatchedTimes(LoginFailed::class, 15);
        Event::assertDispatched(LoginFailed::class, fn (LoginFailed $event) => $event->reason === LoginFailed::REASON_TOO_MANY_FAILURES);
        $this->travel(AuthenticateUser::FAILURE_WINDOW_SECONDS + 1)->seconds();
        $this->attempt(self::PHONE, 'secret123')->assertOk();
    }

    public function test_the_existing_per_ip_limits_still_apply(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
                ->postJson('/api/v1/auth/login', ['login' => self::PHONE, 'password' => "wrong-pass{$i}"])->assertUnauthorized();
        }

        $this->assertApiError($this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->postJson('/api/v1/auth/login', ['login' => self::PHONE, 'password' => 'secret123']), 429);
        $this->attempt(self::PHONE, 'secret123')->assertOk();
    }
}
