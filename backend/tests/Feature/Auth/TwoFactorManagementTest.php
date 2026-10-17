<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\TwoFactorAuthentication;
use App\Domain\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\User;
use App\Support\Auth\RecoveryCodes;
use App\Support\Auth\Totp;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\UsesTwoFactor;
use Tests\Concerns\ValidatesOpenApi;
use Tests\TestCase;

/**
 * Phase 16b (Q10): a Super Admin sets up, renews and turns off two-factor
 * authentication; where it is required, /admin waits for it; the server
 * can turn it off for a lost device.
 */
class TwoFactorManagementTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase, UsesTwoFactor, ValidatesOpenApi;

    private const STATUS = '/api/v1/auth/two-factor';

    private const CONFIRM = '/api/v1/auth/two-factor/confirm';

    private const RECOVERY_CODES = '/api/v1/auth/two-factor/recovery-codes';

    private const DISABLE = '/api/v1/auth/two-factor/disable';

    private const PASSWORD = 'Str0ngPass!';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeInsideAStep();
        $this->admin = User::factory()->superAdmin()->create(['email' => 'boss@example.uz', 'phone' => '+998901234567', 'password' => self::PASSWORD]);
    }

    /** Every request after the first in a test goes through the guard again, as on a server. */
    private function send(string $method, string $uri, array $body = []): TestResponse
    {
        $this->forgetAuthenticatedUser();

        return $this->assertMatchesOpenApi($this->json($method, $uri, $body), $method, $uri);
    }

    /** @return array<string, mixed> */
    private function twoFactorStatus(): array
    {
        return $this->assertApiSuccess($this->send('GET', self::STATUS))['two_factor'];
    }

    private function auditOf(AuditAction $action): AuditLog
    {
        return AuditLog::query()->withoutGlobalScopes()->where('action', $action->value)->sole();
    }

    public function test_set_up_needs_the_password_and_the_first_code_turns_it_on(): void
    {
        $this->tokenFor($this->admin, 'old laptop');
        $this->signedInAs($this->admin);
        $this->assertSame(['enabled' => false, 'confirmed_at' => null, 'recovery_codes_left' => 0, 'required' => false], $this->twoFactorStatus());

        $this->assertSame(['password'], array_keys($this->assertApiError($this->send('POST', self::STATUS, ['password' => 'wrong-pass1']), 422)->json('errors')));
        $setup = $this->assertApiSuccess($this->send('POST', self::STATUS, ['password' => self::PASSWORD]))['setup'];

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $setup['secret']);
        $this->assertSame(Totp::uri($setup['secret'], 'boss@example.uz', (string) config('platform.auth.two_factor_issuer')), $setup['otpauth_url']);
        $this->assertNotSame('', config('platform.auth.two_factor_issuer'));
        $stored = (string) DB::table('users')->where('id', $this->admin->id)->value('two_factor_secret');
        $this->assertStringNotContainsString($setup['secret'], $stored, 'encrypted at rest');
        $this->assertSame($setup['secret'], Crypt::decryptString($stored));
        $this->assertFalse($this->twoFactorStatus()['enabled'], 'nothing is on before the first code');
        $this->assertSame(2, $this->admin->tokens()->count());

        $this->assertSame(['code'], array_keys($this->assertApiError($this->send('POST', self::CONFIRM, ['code' => $this->wrongCode($this->admin)]), 422)->json('errors')));
        $codes = $this->assertApiSuccess($this->send('POST', self::CONFIRM, ['code' => Totp::codeAt($setup['secret'], Totp::step(now()->getTimestamp()))]))['recovery_codes'];

        $this->assertCount(10, $codes);
        $this->assertEqualsCanonicalizing(array_map(RecoveryCodes::hash(...), $codes), $this->admin->twoFactorRecoveryCodes()->pluck('code_hash')->all(), 'only the hashes are stored');
        $this->assertSame(['test-device'], $this->admin->tokens()->pluck('name')->all(), 'every other session ended; this one stays');
        $this->assertSame(['enabled' => true, 'confirmed_at' => now()->toIso8601String(), 'recovery_codes_left' => 10, 'required' => false], $this->twoFactorStatus());
        $this->assertSame($this->admin->id, $this->auditOf(AuditAction::ADMIN_TWO_FACTOR_ENABLED)->actor_id);
        $this->assertSame(202, $this->postJson('/api/v1/auth/login', ['login' => 'boss@example.uz', 'password' => self::PASSWORD])->status());
    }

    public function test_the_code_that_confirmed_cannot_sign_in(): void
    {
        $this->signedInAs($this->admin);
        $secret = $this->assertApiSuccess($this->send('POST', self::STATUS, ['password' => self::PASSWORD]))['setup']['secret'];
        $code = Totp::codeAt($secret, Totp::step(now()->getTimestamp()));
        $this->assertApiSuccess($this->send('POST', self::CONFIRM, ['code' => $code]));

        $challenge = $this->postJson('/api/v1/auth/login', ['login' => 'boss@example.uz', 'password' => self::PASSWORD])->json('data.two_factor.challenge');

        $this->assertApiError($this->postJson('/api/v1/auth/two-factor/challenge', ['challenge' => $challenge, 'code' => $code]), 422);
    }

    public function test_starting_again_replaces_a_key_that_was_never_confirmed(): void
    {
        $this->signedInAs($this->admin);
        $first = $this->assertApiSuccess($this->send('POST', self::STATUS, ['password' => self::PASSWORD]))['setup']['secret'];
        $second = $this->assertApiSuccess($this->send('POST', self::STATUS, ['password' => self::PASSWORD]))['setup']['secret'];
        $this->assertNotSame($first, $second);

        $this->assertApiError($this->send('POST', self::CONFIRM, ['code' => Totp::codeAt($first, Totp::step(now()->getTimestamp()))]), 422);
        $this->assertApiSuccess($this->send('POST', self::CONFIRM, ['code' => Totp::codeAt($second, Totp::step(now()->getTimestamp()))]));
    }

    public function test_set_up_steps_out_of_order_are_refused_with_a_reason(): void
    {
        $this->signedInAs($this->admin);
        $this->assertApiError($this->send('POST', self::CONFIRM, ['code' => '123456']), 409)->assertJsonPath('code', 'two_factor_not_pending');
        $this->assertApiError($this->send('POST', self::RECOVERY_CODES, ['password' => self::PASSWORD, 'code' => '123456']), 409)->assertJsonPath('code', 'two_factor_not_enabled');
        $this->assertApiError($this->send('POST', self::DISABLE, ['password' => self::PASSWORD, 'code' => '123456']), 409)->assertJsonPath('code', 'two_factor_not_enabled');

        $this->enableTwoFactor($this->admin);
        $this->assertApiError($this->send('POST', self::STATUS, ['password' => self::PASSWORD]), 409)->assertJsonPath('code', 'two_factor_already_enabled');
        $this->assertApiError($this->send('POST', self::CONFIRM, ['code' => $this->totp($this->admin)]), 409)->assertJsonPath('code', 'two_factor_already_enabled');
        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->count());
    }

    public function test_new_recovery_codes_need_the_password_and_a_code_and_replace_the_old_ones(): void
    {
        $old = $this->enableTwoFactor($this->admin);
        $this->signedInAs($this->admin);

        $this->assertSame(['password'], array_keys($this->assertApiError($this->send('POST', self::RECOVERY_CODES, ['password' => 'wrong-pass1', 'code' => $this->totp($this->admin)]), 422)->json('errors')));
        $this->assertSame(['code'], array_keys($this->assertApiError($this->send('POST', self::RECOVERY_CODES, ['password' => self::PASSWORD, 'code' => $this->wrongCode($this->admin)]), 422)->json('errors')));
        $this->assertSame(1, RateLimiter::attempts(TwoFactorAuthentication::failuresKey($this->admin)), 'a wrong code counts toward the lock');

        $new = $this->assertApiSuccess($this->send('POST', self::RECOVERY_CODES, ['password' => self::PASSWORD, 'code' => $this->totp($this->admin)]))['recovery_codes'];

        $this->assertCount(10, $new);
        $this->assertSame([], array_intersect($old, $new));
        $this->assertEqualsCanonicalizing(array_map(RecoveryCodes::hash(...), $new), $this->admin->twoFactorRecoveryCodes()->pluck('code_hash')->all());
        $this->assertSame(0, RateLimiter::attempts(TwoFactorAuthentication::failuresKey($this->admin)));
        $this->assertSame($this->admin->id, $this->auditOf(AuditAction::ADMIN_RECOVERY_CODES_REGENERATED)->actor_id);
    }

    public function test_turning_it_off_needs_the_password_and_a_code_and_ends_the_other_sessions(): void
    {
        $this->enableTwoFactor($this->admin);
        $this->tokenFor($this->admin, 'old laptop');
        $this->signedInAs($this->admin);

        $this->assertSame(['password'], array_keys($this->assertApiError($this->send('POST', self::DISABLE, ['password' => 'wrong-pass1', 'code' => $this->totp($this->admin)]), 422)->json('errors')));
        $this->assertEqualsCanonicalizing(['code', 'recovery_code'], array_keys($this->assertApiError($this->send('POST', self::DISABLE, ['password' => self::PASSWORD]), 422)->json('errors')));
        $this->assertSame(['code'], array_keys($this->assertApiError($this->send('POST', self::DISABLE, ['password' => self::PASSWORD, 'code' => $this->wrongCode($this->admin)]), 422)->json('errors')));
        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());

        $this->assertApiSuccess($this->send('POST', self::DISABLE, ['password' => self::PASSWORD, 'code' => $this->totp($this->admin)]));

        $admin = $this->admin->fresh();
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_last_used_step);
        $this->assertSame(0, $admin->twoFactorRecoveryCodes()->count());
        $this->assertSame(['test-device'], $admin->tokens()->pluck('name')->all());
        $this->assertSame(['enabled' => false, 'confirmed_at' => null, 'recovery_codes_left' => 0, 'required' => false], $this->twoFactorStatus());
        $log = $this->auditOf(AuditAction::ADMIN_TWO_FACTOR_DISABLED);
        $this->assertSame([$this->admin->id, ['via' => 'self']], [$log->actor_id, $log->metadata]);
        $this->assertArrayHasKey('token', $this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => 'boss@example.uz', 'password' => self::PASSWORD])));
    }

    public function test_a_recovery_code_can_turn_it_off_instead_of_a_code(): void
    {
        $codes = $this->enableTwoFactor($this->admin);
        $this->signedInAs($this->admin);

        $wrong = $this->assertApiError($this->send('POST', self::DISABLE, ['password' => self::PASSWORD, 'recovery_code' => 'AAAAA-AAAAA']), 422);
        $this->assertSame(['recovery_code'], array_keys($wrong->json('errors')));

        $this->assertApiSuccess($this->send('POST', self::DISABLE, ['password' => self::PASSWORD, 'recovery_code' => strtolower($codes[9])]));
        $this->assertFalse($this->admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_where_it_is_required_admin_waits_for_it_and_set_up_still_works(): void
    {
        config(['platform.auth.super_admin_two_factor' => 'required']);
        $this->signedInAs($this->admin);

        $refused = $this->send('GET', '/api/v1/admin/permissions');
        $this->assertApiError($refused, 403)->assertJsonPath('code', 'two_factor_setup_required');
        $this->assertSame('Set up two-factor authentication to continue.', $refused->json('message'));
        $this->assertTrue($this->twoFactorStatus()['required']);
        $this->assertApiSuccess($this->send('GET', '/api/v1/auth/me'));

        // A key waiting for its first code is not enough.
        $secret = $this->assertApiSuccess($this->send('POST', self::STATUS, ['password' => self::PASSWORD]))['setup']['secret'];
        $this->assertApiError($this->send('GET', '/api/v1/admin/permissions'), 403);

        $this->assertApiSuccess($this->send('POST', self::CONFIRM, ['code' => Totp::codeAt($secret, Totp::step(now()->getTimestamp()))]));
        $this->assertApiSuccess($this->send('GET', '/api/v1/admin/permissions'));
    }

    public function test_where_it_is_required_no_record_is_looked_up_first(): void
    {
        config(['platform.auth.super_admin_two_factor' => 'required']);
        $factory = Factory::factory()->create();
        $this->signedInAs($this->admin);

        // An existing id and an unknown one answer the same: nothing is revealed.
        foreach (["/api/v1/admin/factories/{$factory->id}", '/api/v1/admin/factories/999999999', "/api/v1/admin/factories/{$factory->id}/subscription"] as $uri) {
            $this->assertApiError($this->send('GET', $uri), 403)->assertJsonPath('code', 'two_factor_setup_required');
        }
    }

    public function test_where_it_is_optional_admin_works_without_it(): void
    {
        $this->signedInAs($this->admin);

        $this->assertApiSuccess($this->send('GET', '/api/v1/admin/permissions'));
        $this->assertFalse($this->twoFactorStatus()['required']);
    }

    public function test_anything_but_optional_means_required(): void
    {
        foreach ([['optional', false], ['required', true], ['off', true], ['OPTIONAL', true], ['', true], [null, true]] as [$value, $required]) {
            config(['platform.auth.super_admin_two_factor' => $value]);
            $this->assertSame($required, TwoFactorAuthentication::required(), var_export($value, true));
        }
    }

    public function test_the_server_can_turn_it_off_for_a_lost_device(): void
    {
        $this->enableTwoFactor($this->admin);
        $this->tokenFor($this->admin, 'phone');
        $this->tokenFor($this->admin, 'laptop');

        $this->artisan('auth:two-factor:disable', ['login' => '+998 90 123-45-67'])
            ->expectsConfirmation("Turn off two-factor authentication of Super Admin #{$this->admin->id} and end every session?", 'no')
            ->assertFailed();
        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());

        $this->artisan('auth:two-factor:disable', ['login' => 'Boss@Example.UZ', '--force' => true])
            ->expectsOutputToContain('2 session(s) ended')
            ->assertSuccessful();

        $this->assertFalse($this->admin->fresh()->hasTwoFactorEnabled());
        $this->assertSame(0, $this->admin->twoFactorRecoveryCodes()->count());
        $this->assertSame(0, $this->admin->tokens()->count(), 'every session ends');
        $log = $this->auditOf(AuditAction::ADMIN_TWO_FACTOR_DISABLED);
        $this->assertSame([null, $this->admin->id, ['via' => 'console']], [$log->actor_id, $log->subject_id, $log->metadata]);

        $this->artisan('auth:two-factor:disable', ['login' => 'boss@example.uz', '--force' => true])
            ->expectsOutputToContain('nothing to do')
            ->assertSuccessful();
    }

    public function test_the_server_command_works_when_the_key_cannot_be_read(): void
    {
        $this->enableTwoFactor($this->admin);
        $this->tokenFor($this->admin, 'phone');
        // As after an APP_KEY change without APP_PREVIOUS_KEYS.
        $foreign = new Encrypter(random_bytes(32), (string) config('app.cipher'));
        DB::table('users')->where('id', $this->admin->id)->update(['two_factor_secret' => $foreign->encryptString(Totp::generateSecret())]);

        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled(), 'known without decrypting');
        $this->artisan('auth:two-factor:disable', ['login' => 'boss@example.uz', '--force' => true])
            ->expectsOutputToContain('1 session(s) ended')
            ->assertSuccessful();

        $this->assertFalse($this->admin->fresh()->hasTwoFactorEnabled());
        $this->assertArrayHasKey('token', $this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => 'boss@example.uz', 'password' => self::PASSWORD])));
    }

    public function test_the_server_command_finds_super_admins_only(): void
    {
        $customer = User::factory()->customer()->create(['email' => 'mijoz@example.uz']);
        $this->enableTwoFactor($customer);

        foreach (['mijoz@example.uz', 'nobody@example.uz', '+998909999999'] as $login) {
            $this->artisan('auth:two-factor:disable', ['login' => $login, '--force' => true])
                ->expectsOutputToContain('No Super Admin signs in with that e-mail or phone.')
                ->assertFailed();
        }
        $this->assertTrue($customer->fresh()->hasTwoFactorEnabled());
    }
}
