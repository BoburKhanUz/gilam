<?php

namespace Tests\Feature\Auth;

use App\Events\Auth\LoginFailed;
use App\Events\Auth\UserLoggedIn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'phone' => '+998901112233',
            'email' => 'aziz@example.com',
            'password' => 'secret123',
        ]);
    }

    public static function validIdentifiers(): array
    {
        return [
            'E.164 phone' => ['+998901112233'],
            'formatted phone' => ['+998 (90) 111-22-33'],
            '00-prefixed phone' => ['00998901112233'],
            'email' => ['aziz@example.com'],
            'email in other case' => ['AZIZ@Example.com'],
        ];
    }

    #[DataProvider('validIdentifiers')]
    public function test_valid_credentials_return_a_token(string $login): void
    {
        $data = $this->assertApiSuccess($this->postJson('/api/v1/auth/login', [
            'login' => $login,
            'password' => 'secret123',
            'device_name' => 'Pixel 8',
        ]));

        $this->assertSame($this->user->id, $data['user']['id']);
        $this->assertSame('Bearer', $data['token']['type']);
        $this->assertStringContainsString('|cp_', $data['token']['access_token']);
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $this->user->id, 'name' => 'Pixel 8']);
    }

    public function test_successful_login_records_time_and_event(): void
    {
        Event::fake([UserLoggedIn::class]);

        $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'secret123'])->assertOk();

        $this->assertNotNull($this->user->fresh()->last_login_at);
        Event::assertDispatched(UserLoggedIn::class, fn (UserLoggedIn $e) => $e->user->is($this->user));
    }

    public function test_wrong_password_is_rejected_with_401(): void
    {
        $response = $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'wrong-password1']);

        $this->assertApiError($response, 401)->assertJsonPath('message', 'Invalid credentials.');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unknown_account_is_indistinguishable_from_wrong_password(): void
    {
        $unknown = $this->postJson('/api/v1/auth/login', ['login' => '+998909999999', 'password' => 'secret123']);
        $wrong = $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'wrong-password1']);

        $this->assertApiError($unknown, 401);
        $this->assertSame($wrong->json(), $unknown->json());
    }

    public function test_failed_login_event_never_carries_the_identifier_or_password(): void
    {
        Event::fake([LoginFailed::class]);

        $this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'wrong-password1']);

        Event::assertDispatched(LoginFailed::class, function (LoginFailed $event) {
            $context = json_encode($event->context());

            return $event->reason === LoginFailed::REASON_INVALID_CREDENTIALS
                && ! str_contains($context, '998901112233')
                && ! str_contains($context, 'wrong-password1');
        });
    }

    public function test_suspended_account_cannot_log_in(): void
    {
        $this->user->forceFill(['status' => 'suspended'])->save();

        $this->assertApiError($this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'secret123']), 403)
            ->assertJsonPath('message', 'Your account is suspended.');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_missing_fields_are_a_validation_error_not_an_auth_error(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/login', []), 422)
            ->assertJsonValidationErrors(['login', 'password']);
    }
}
