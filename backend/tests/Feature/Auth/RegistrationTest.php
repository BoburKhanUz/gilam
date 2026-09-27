<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Events\Auth\UserRegistered;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Aziz Karimov',
            'phone' => '+998901112233',
            'email' => 'aziz@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_name' => 'iPhone 15',
        ], $overrides);
    }

    public function test_customer_can_register_and_receives_a_working_token(): void
    {
        Event::fake([UserRegistered::class]);

        $data = $this->assertApiSuccess($this->postJson('/api/v1/auth/register', $this->payload()), 201);

        $this->assertSame('customer', $data['user']['role']);
        $this->assertSame('active', $data['user']['status']);
        $this->assertSame('+998901112233', $data['user']['phone']);
        $this->assertSame('Bearer', $data['token']['type']);
        $this->assertNotNull($data['token']['expires_at']);
        Event::assertDispatched(UserRegistered::class);

        $this->withToken($data['token']['access_token'])->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.user.id', $data['user']['id']);
    }

    public function test_registration_always_creates_a_customer(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $this->assertSame(UserRole::CUSTOMER, User::sole()->role);
    }

    public function test_registration_creates_the_customer_profile(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $this->assertSame('uz', User::sole()->customerProfile->preferred_locale);
    }

    public function test_phone_and_email_are_normalized(): void
    {
        $data = $this->assertApiSuccess($this->postJson('/api/v1/auth/register', $this->payload([
            'phone' => '00998 (90) 111-22-33',
            'email' => '  Aziz@Example.COM ',
        ])), 201);

        $this->assertSame('+998901112233', $data['user']['phone']);
        $this->assertSame('aziz@example.com', $data['user']['email']);
    }

    public function test_email_is_optional(): void
    {
        $data = $this->assertApiSuccess($this->postJson('/api/v1/auth/register', $this->payload(['email' => null])), 201);

        $this->assertNull($data['user']['email']);
    }

    public function test_password_is_stored_hashed(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $user = User::sole();
        $this->assertNotSame('secret123', $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public static function privilegedRoles(): array
    {
        return [
            'super admin' => ['super_admin'],
            'factory owner' => ['factory_owner'],
            'employee' => ['employee'],
            'uppercase enum name' => ['SUPER_ADMIN'],
        ];
    }

    #[DataProvider('privilegedRoles')]
    public function test_registration_rejects_any_role_field(string $role): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload(['role' => $role]));

        $this->assertApiError($response, 422)->assertJsonValidationErrors('role');
        $this->assertDatabaseCount('users', 0);
    }

    public static function privilegedFields(): array
    {
        return [
            'status' => ['status', 'active'],
            'factory_id' => ['factory_id', 1],
            'owner_id' => ['owner_id', 1],
            'permissions' => ['permissions', ['employees.create']],
            'is_admin' => ['is_admin', true],
        ];
    }

    #[DataProvider('privilegedFields')]
    public function test_registration_rejects_other_privileged_fields(string $field, mixed $value): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload([$field => $value]));

        $this->assertApiError($response, 422)->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_fields_return_validation_errors(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/register', []), 422)
            ->assertJsonValidationErrors(['name', 'phone', 'password']);
    }

    public static function invalidPayloads(): array
    {
        return [
            'phone without country code' => [['phone' => '901112233'], 'phone'],
            'phone with letters' => [['phone' => '+99890ABC2233'], 'phone'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'password confirmation mismatch' => [['password_confirmation' => 'different1'], 'password'],
            'password too short' => [['password' => 'ab1', 'password_confirmation' => 'ab1'], 'password'],
            'password without numbers' => [['password' => 'onlyletters', 'password_confirmation' => 'onlyletters'], 'password'],
            'password over bcrypt limit' => [['password' => str_repeat('a1', 37), 'password_confirmation' => str_repeat('a1', 37)], 'password'],
            'name too short' => [['name' => 'A'], 'name'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_data_is_rejected(array $overrides, string $field): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/register', $this->payload($overrides)), 422)
            ->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_phone_must_be_unique_even_when_formatted_differently(): void
    {
        User::factory()->create(['phone' => '+998901112233']);

        $this->assertApiError($this->postJson('/api/v1/auth/register', $this->payload(['phone' => '+998 90 111 22 33'])), 422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_email_must_be_unique_case_insensitively(): void
    {
        User::factory()->create(['email' => 'aziz@example.com']);

        $this->assertApiError($this->postJson('/api/v1/auth/register', $this->payload(['email' => 'AZIZ@example.com'])), 422)
            ->assertJsonValidationErrors('email');
    }
}
