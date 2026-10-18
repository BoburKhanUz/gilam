<?php

namespace Tests\Feature\Platform;

use App\Actions\Auth\AuthenticateUser;
use App\Domain\Audit\AuditAction;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\ValidatesOpenApi;
use Tests\TestCase;

/** Phase 16b (Q13): the Super Admin finds a customer and resets a forgotten password. */
class CustomerPasswordResetTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase, ValidatesOpenApi;

    private const LOOKUP = '/api/v1/admin/customers/lookup';

    private function resetUri(User $user): string
    {
        return "/api/v1/admin/customers/{$user->id}/reset-password";
    }

    public function test_a_customer_is_found_by_the_exact_phone_or_e_mail_they_sign_in_with(): void
    {
        $customer = $this->customer(['phone' => '+998901112233', 'email' => 'dilnoza@example.com', 'last_login_at' => now()->subDay()]);

        foreach (['+998 90 111-22-33', '(+998) 90.111.22.33', '00998901112233', 'Dilnoza@Example.COM'] as $login) {
            $uri = self::LOOKUP.'?'.http_build_query(['login' => $login]);
            $response = $this->assertMatchesOpenApi($this->asSuperAdmin()->getJson($uri), 'GET', $uri);
            $data = $this->assertApiSuccess($response);
            $this->assertSame($customer->id, $data['customer']['id'], $login);
        }

        $this->assertSame(['id', 'name', 'phone', 'email', 'status', 'created_at', 'last_login_at'], array_keys($data['customer']));
        $this->assertStringNotContainsString('password', (string) $response->getContent());
    }

    public function test_only_customers_are_found_and_there_is_no_partial_search(): void
    {
        $customer = $this->customer(['phone' => '+998901112233', 'email' => 'dilnoza@example.com']);
        $owner = Factory::factory()->create()->owner;
        $admin = User::factory()->superAdmin()->create(['email' => 'boss@example.com']);

        foreach ([$owner->phone, $admin->email, '+99890111223', 'dilnoza', '%', 'dilnoza@example', '+998901112234'] as $login) {
            $this->assertApiError($this->asSuperAdmin()->getJson(self::LOOKUP.'?'.http_build_query(['login' => $login])), 404);
        }

        $uri = self::LOOKUP;
        $this->assertMatchesOpenApi($this->assertApiError($this->asSuperAdmin()->getJson($uri), 422), 'GET', $uri);
        $this->assertApiError($this->asSuperAdmin()->getJson(self::LOOKUP.'?'.http_build_query(['login' => str_repeat('9', 256)])), 422);
        $this->assertNotNull($customer->fresh());
    }

    public function test_reset_sets_the_password_ends_every_session_and_is_audited_without_values(): void
    {
        $customer = $this->customer(['phone' => '+998901112233']);
        $phoneToken = $this->tokenFor($customer, 'phone');
        $this->tokenFor($customer, 'tablet');
        $admin = User::factory()->superAdmin()->create();

        $uri = $this->resetUri($customer);
        $response = $this->signedInAs($admin)->postJson($uri, $this->validPassword('Temp12345'));
        $this->assertMatchesOpenApi($response, 'POST', $uri);
        $this->assertApiSuccess($response);

        $this->assertTrue(Hash::check('Temp12345', $customer->fresh()->password));
        $this->assertSame(0, $customer->tokens()->count());
        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($phoneToken)->getJson('/api/v1/auth/me'), 401);

        $log = AuditLog::query()->withoutGlobalScopes()->where('action', AuditAction::ADMIN_CUSTOMER_PASSWORD_RESET->value)->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame($customer->id, $log->subject_id);
        $this->assertNull($log->factory_id);
        $this->assertSame([], $log->metadata ?? []);
        $this->assertStringNotContainsString('Temp12345', (string) json_encode($log->toArray()));

        // A platform action: listed with its details and the Super Admin's name.
        $entry = collect($this->assertApiSuccess($this->signedInAs($admin)->getJson('/api/v1/admin/audit-logs'))['items'])
            ->firstWhere('action', AuditAction::ADMIN_CUSTOMER_PASSWORD_RESET->value);
        $this->assertSame('platform', $entry['scope']);
        $this->assertSame($admin->name, $entry['actor']['name']);

        $this->forgetAuthenticatedUser();
        $this->assertApiSuccess($this->anonymous()->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'Temp12345', 'device_name' => 'phone']));
    }

    public function test_reset_lifts_the_failed_login_lock_of_the_phone_and_the_e_mail(): void
    {
        $customer = $this->customer(['phone' => '+998901112233', 'email' => 'dilnoza@example.com']);

        foreach (['+998901112233', 'dilnoza@example.com'] as $login) {
            foreach (range(1, AuthenticateUser::MAX_FAILURES) as $i) {
                $this->withServerVariables(['REMOTE_ADDR' => "10.0.{$i}.1"])
                    ->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'wrong-guess-1', 'device_name' => 'phone']);
            }
            $this->assertApiError($this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
                ->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'wrong-guess-1', 'device_name' => 'phone']), 429);
        }

        $this->assertApiSuccess($this->asSuperAdmin()->postJson($this->resetUri($customer), $this->validPassword('Temp12345')));

        $this->forgetAuthenticatedUser();
        foreach (['+998901112233', 'dilnoza@example.com'] as $login) {
            $this->assertApiSuccess($this->anonymous()->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
                ->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'Temp12345', 'device_name' => 'phone']));
        }
    }

    public function test_a_suspended_customer_gets_the_new_password_but_stays_suspended(): void
    {
        $customer = $this->customer(['phone' => '+998901112233', 'status' => UserStatus::SUSPENDED]);

        $this->assertApiSuccess($this->asSuperAdmin()->postJson($this->resetUri($customer), $this->validPassword('Temp12345')));

        $this->assertSame(UserStatus::SUSPENDED, $customer->fresh()->status);
        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->anonymous()->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'Temp12345', 'device_name' => 'phone']), 403);
    }

    public function test_reset_refuses_accounts_that_are_not_customers(): void
    {
        $owner = Factory::factory()->create()->owner;
        $employee = User::factory()->employee()->create();
        $otherAdmin = User::factory()->superAdmin()->create();

        foreach ([$owner, $employee, $otherAdmin] as $user) {
            $before = $user->fresh()->password;
            $this->tokenFor($user);
            $this->assertApiError($this->asSuperAdmin()->postJson($this->resetUri($user), $this->validPassword('Temp12345')), 404);
            $this->assertSame($before, $user->fresh()->password);
            $this->assertSame(1, $user->tokens()->count());
        }

        $this->assertApiError($this->asSuperAdmin()->postJson('/api/v1/admin/customers/999999/reset-password', $this->validPassword('Temp12345')), 404);
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->count());
    }

    public function test_the_new_password_follows_the_platform_rules(): void
    {
        $customer = $this->customer();
        $before = $customer->password;

        $this->assertApiError($this->asSuperAdmin()->postJson($this->resetUri($customer), ['password' => 'short1', 'password_confirmation' => 'short1']), 422)
            ->assertJsonValidationErrors(['password'], 'errors');
        $this->assertApiError($this->asSuperAdmin()->postJson($this->resetUri($customer), ['password' => 'Temp12345', 'password_confirmation' => 'Temp12346']), 422)
            ->assertJsonValidationErrors(['password'], 'errors');
        $this->assertApiError($this->asSuperAdmin()->postJson($this->resetUri($customer), ['password' => 'onlyletters', 'password_confirmation' => 'onlyletters']), 422);

        $this->assertSame($before, $customer->fresh()->password);
    }

    public function test_only_the_super_admin_may_look_up_or_reset(): void
    {
        $factory = Factory::factory()->create();
        $customer = $this->customer(['phone' => '+998901112233']);
        $other = $this->customer();
        $before = $customer->password;
        $lookup = self::LOOKUP.'?login=%2B998901112233';

        foreach ([$this->signedInAs($other), $this->asOwnerOf($factory), $this->asEmployeeOf($factory)] as $client) {
            $this->assertApiError($client->getJson($lookup), 403);
            $this->assertApiError($client->postJson($this->resetUri($customer), $this->validPassword('Temp12345')), 403);
        }
        $this->assertApiError($this->anonymous()->getJson($lookup), 401);
        $this->assertApiError($this->anonymous()->postJson($this->resetUri($customer), $this->validPassword('Temp12345')), 401);

        $this->assertSame($before, $customer->fresh()->password);
    }
}
