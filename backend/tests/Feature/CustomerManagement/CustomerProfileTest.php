<?php

namespace Tests\Feature\CustomerManagement;

use App\Domain\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\CustomerProfile;
use App\Models\Factory;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    public function test_customer_reads_own_profile(): void
    {
        $customer = $this->customer(['name' => 'Nodira K', 'phone' => '+998901112233', 'email' => 'n@example.com', 'phone_verified_at' => null]);

        $data = $this->assertApiSuccess($this->signedInAs($customer)->getJson('/api/v1/customer/profile'))['profile'];

        $this->assertSame('Nodira K', $data['name']);
        $this->assertSame('+998901112233', $data['phone']);
        $this->assertFalse($data['verification']['phone_verified']);
        $this->assertSame('uz', $data['preferred_locale']);
        $this->assertNull($data['avatar_url']);
        $this->assertSame('active', $data['status']);
        foreach (['id', 'user_id', 'password', 'role', 'remember_token'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $data);
        }
    }

    public function test_a_customer_without_a_profile_row_gets_one(): void
    {
        $legacy = User::factory()->customer()->create();

        $this->assertApiSuccess($this->signedInAs($legacy)->getJson('/api/v1/customer/profile'));
        $this->assertSame(1, CustomerProfile::where('user_id', $legacy->id)->count());
    }

    public function test_only_customers_reach_the_customer_surface(): void
    {
        $factory = Factory::factory()->create();
        $this->assertApiError($this->anonymous()->getJson('/api/v1/customer/profile'), 401);

        foreach ([$factory->owner, $this->employeeOf($factory)->user, User::factory()->superAdmin()->create()] as $user) {
            $this->assertApiError($this->signedInAs($user)->getJson('/api/v1/customer/profile'), 403);
            $this->assertApiError($this->signedInAs($user)->patchJson('/api/v1/customer/profile', ['name' => 'Impersonator']), 403);
        }
    }

    public function test_suspended_customer_is_locked_out(): void
    {
        $customer = $this->customer();
        $token = $this->tokenFor($customer);
        $customer->forceFill(['status' => 'suspended'])->save();

        $this->forgetAuthenticatedUser();
        $this->assertApiError($this->withToken($token)->getJson('/api/v1/customer/profile'), 403);
    }

    public function test_update_names_and_locale_with_field_only_audit(): void
    {
        $customer = $this->customer(['name' => 'Old Name']);

        $data = $this->assertApiSuccess($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', [
            'name' => 'New Name', 'first_name' => 'New', 'last_name' => 'Name', 'preferred_locale' => 'ru',
        ]))['profile'];

        $this->assertSame('New Name', $data['name']);
        $this->assertSame('ru', $data['preferred_locale']);

        $log = AuditLog::sole();
        $this->assertSame(AuditAction::CUSTOMER_PROFILE_UPDATED->value, $log->action);
        $this->assertNull($log->factory_id);
        $this->assertEqualsCanonicalizing(['name', 'first_name', 'last_name', 'preferred_locale'], $log->metadata['fields']);
        $this->assertStringNotContainsString('New Name', json_encode($log->metadata));
    }

    public function test_email_change_needs_current_password_and_resets_verification(): void
    {
        $customer = $this->customer(['email' => 'old@example.com', 'email_verified_at' => now()]);

        $this->assertApiError($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', ['email' => 'new@example.com']), 422)
            ->assertJsonValidationErrors(['current_password'], 'errors');
        $this->assertApiError($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', ['email' => 'new@example.com', 'current_password' => 'wrong-one1']), 422)
            ->assertJsonValidationErrors(['current_password'], 'errors');

        $taken = User::factory()->create(['email' => 'taken@example.com']);
        $this->assertApiError($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', ['email' => $taken->email, 'current_password' => 'password']), 422)
            ->assertJsonValidationErrors(['email'], 'errors');

        $data = $this->assertApiSuccess($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', ['email' => 'New@Example.com', 'current_password' => 'password']))['profile'];
        $this->assertSame('new@example.com', $data['email']);
        $this->assertFalse($data['verification']['email_verified']);
        $this->assertNull($customer->fresh()->email_verified_at);

        // Same e-mail again needs no password.
        $this->assertApiSuccess($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', ['email' => 'new@example.com']));
        $this->assertStringNotContainsString('password', json_encode(AuditLog::pluck('metadata')));
    }

    public function test_privileged_and_unchangeable_fields_are_rejected(): void
    {
        $customer = $this->customer(['phone' => '+998901112233']);

        $this->assertApiError($this->signedInAs($customer)->patchJson('/api/v1/customer/profile', [
            'phone' => '+998909999999', 'role' => 'super_admin', 'status' => 'active', 'factory_id' => 1,
            'permissions' => ['orders.view'], 'phone_verified_at' => now()->toIso8601String(), 'outstanding' => 0, 'password' => 'Newpass123',
        ]), 422)->assertJsonValidationErrors(['phone', 'role', 'status', 'factory_id', 'permissions', 'phone_verified_at', 'outstanding', 'password'], 'errors');

        $fresh = $customer->fresh();
        $this->assertSame('+998901112233', $fresh->phone);
        $this->assertSame('customer', $fresh->role->value);
        $this->assertNull($fresh->phone_verified_at);
    }

    public function test_avatar_upload_replace_and_remove(): void
    {
        Storage::fake(config('filesystems.default'));
        $customer = $this->customer();
        $disk = Storage::disk(config('filesystems.default'));

        $data = $this->assertApiSuccess($this->signedInAs($customer)->post('/api/v1/customer/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300),
        ], ['Accept' => 'application/json']))['profile'];
        $this->assertNotNull($data['avatar_url']);
        $first = Media::sole();
        $this->assertSame('customer_profile', $first->model_type);
        $this->assertStringStartsWith("customers/{$customer->customerProfile->id}/avatar/", $first->path);

        $this->assertApiSuccess($this->signedInAs($customer)->post('/api/v1/customer/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('me2.png', 200, 200),
        ], ['Accept' => 'application/json']));
        $this->assertSame(1, Media::count());
        $disk->assertMissing($first->path);

        $second = Media::sole();
        $this->assertNull($this->assertApiSuccess($this->signedInAs($customer)->deleteJson('/api/v1/customer/profile/avatar'))['profile']['avatar_url']);
        $this->assertSame(0, Media::count());
        $disk->assertMissing($second->path);

        $this->assertSame('There was no avatar.', $this->signedInAs($customer)->deleteJson('/api/v1/customer/profile/avatar')->json('message'));
        $this->assertSame(
            [AuditAction::CUSTOMER_AVATAR_UPDATED->value, AuditAction::CUSTOMER_AVATAR_UPDATED->value, AuditAction::CUSTOMER_AVATAR_REMOVED->value],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_avatar_validation_and_rate_limit(): void
    {
        Storage::fake(config('filesystems.default'));
        $customer = $this->customer();

        foreach ([
            UploadedFile::fake()->create('evil.php', 5, 'application/x-php'),
            UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf'),
            UploadedFile::fake()->image('huge.png', 300, 300)->size(5000),
            UploadedFile::fake()->image('tiny.png', 16, 16),
        ] as $file) {
            $this->assertApiError($this->signedInAs($customer)->post('/api/v1/customer/profile/avatar', ['avatar' => $file], ['Accept' => 'application/json']), 422);
        }
        $this->assertSame(0, Media::count());

        // 10 per minute per customer (4 used above).
        for ($i = 0; $i < 6; $i++) {
            $this->signedInAs($customer)->post('/api/v1/customer/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 100, 100)], ['Accept' => 'application/json']);
        }
        $this->assertApiError($this->signedInAs($customer)->post('/api/v1/customer/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 100, 100)], ['Accept' => 'application/json']), 429);
    }
}
