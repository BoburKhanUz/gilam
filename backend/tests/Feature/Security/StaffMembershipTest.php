<?php

namespace Tests\Feature\Security;

use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationType;
use App\Enums\EmployeeStatus;
use App\Enums\FactoryStatus;
use App\Models\DeviceToken;
use App\Models\Factory;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

/**
 * Phase 14, D3 (F3, C1, C5): factory staff reach their notifications and
 * push devices only with an active membership — active factory, active
 * employment — exactly like the organization surface. Tokens and devices
 * are left in place (reactivation restores access); customers unchanged.
 */
class StaffMembershipTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    private const TOKEN = 'dGVzdC1mY20tdG9rZW4:APA91bH_staff-token.value';

    private function notify(User $user): UserNotification
    {
        $this->app->make(NotificationPublisher::class)->publish(NotificationType::ORDER_NEW,
            ['order_id' => 1, 'order_number' => 'GW-2026-000001'], null, "membership:{$user->id}", [$user]);

        return UserNotification::query()->for($user)->sole();
    }

    /** @return array<string, TestResponse> every notifications / devices endpoint, called as the signed-in user */
    private function everyEndpoint(UserNotification $notification): array
    {
        return [
            'list' => $this->getJson('/api/v1/notifications'),
            'unread count' => $this->getJson('/api/v1/notifications/unread-count'),
            'mark read' => $this->postJson("/api/v1/notifications/{$notification->id}/read"),
            'mark all read' => $this->postJson('/api/v1/notifications/read-all'),
            'register device' => $this->postJson('/api/v1/devices', ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']),
            'remove device' => $this->deleteJson('/api/v1/devices', ['token' => self::TOKEN]),
        ];
    }

    private function assertRefusedEverywhere(User $user, string $who): void
    {
        $notification = $this->notify($user);
        $this->signedInAs($user);

        foreach ($this->everyEndpoint($notification) as $endpoint => $response) {
            $this->assertApiError($response, 403);
            $this->assertSame('You do not have an active factory membership.', $response->json('message'), "{$who}: {$endpoint}");
        }
        $this->assertNull($notification->fresh()->read_at, "{$who}: nothing was marked read");
    }

    private function assertAllowedEverywhere(User $user, string $who): void
    {
        $notification = $this->notify($user);
        $this->signedInAs($user);

        foreach ($this->everyEndpoint($notification) as $endpoint => $response) {
            $this->assertContains($response->status(), [200, 201], "{$who}: {$endpoint} → {$response->status()}");
        }
    }

    public function test_active_staff_and_customers_keep_every_endpoint(): void
    {
        $factory = Factory::factory()->create();

        $this->assertAllowedEverywhere($factory->owner, 'owner');
        $this->assertAllowedEverywhere($this->employeeOf($factory)->user, 'employee');
        $this->assertAllowedEverywhere($this->customer(), 'customer');
    }

    public function test_a_deactivated_employee_is_refused_every_endpoint(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);
        $employee->forceFill(['status' => EmployeeStatus::INACTIVE])->save();

        $this->assertRefusedEverywhere($employee->user, 'inactive employee');
        $this->assertApiSuccess($this->signedInAs($employee->user)->getJson('/api/v1/auth/me'), 200);
    }

    public function test_staff_of_a_suspended_factory_are_refused_every_endpoint(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);
        $factory->forceFill(['status' => FactoryStatus::SUSPENDED])->save();

        $this->assertRefusedEverywhere($factory->owner, 'owner of a suspended factory');
        $this->assertRefusedEverywhere($employee->user, 'employee of a suspended factory');
    }

    /** FINAL_SYSTEM_CHECK.md C2: the suspension is named, so the apps can say only the platform can lift it. */
    public function test_a_suspended_factory_is_named_in_the_refusal(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);
        $factory->forceFill(['status' => FactoryStatus::SUSPENDED])->save();

        foreach (['owner' => $factory->owner, 'employee' => $employee->user] as $who => $user) {
            foreach (['/api/v1/organization/context', '/api/v1/organization/orders', '/api/v1/notifications'] as $uri) {
                $this->assertApiError($this->signedInAs($user)->getJson($uri), 403)->assertJsonPath('code', 'factory_suspended');
            }
        }

        // The employee's own access off as well: the plain refusal (the owner decides), as for any inactive employee.
        $employee->forceFill(['status' => EmployeeStatus::INACTIVE])->save();
        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/organization/context'), 403)->assertJsonMissingPath('code');
        $factory->forceFill(['status' => FactoryStatus::ACTIVE])->save();
        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/organization/context'), 403)->assertJsonMissingPath('code');
    }

    public function test_a_customer_is_never_affected_by_factory_state(): void
    {
        $factory = Factory::factory()->suspended()->create();
        $customer = $this->customer();

        $this->assertAllowedEverywhere($customer, 'customer');
        $this->assertTrue($factory->status === FactoryStatus::SUSPENDED);
    }

    public function test_devices_and_tokens_stay_and_reactivation_restores_access(): void
    {
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory);
        $this->notify($employee->user);
        $this->assertApiSuccess($this->signedInAs($employee->user)->postJson('/api/v1/devices',
            ['token' => self::TOKEN, 'platform' => 'android', 'locale' => 'uz']), 201);

        $employee->forceFill(['status' => EmployeeStatus::INACTIVE])->save();
        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/notifications'), 403);
        $this->assertSame(1, DeviceToken::query()->where('user_id', $employee->user_id)->count(), 'the device is left in place (D3)');

        $employee->forceFill(['status' => EmployeeStatus::ACTIVE])->save();
        $data = $this->assertApiSuccess($this->signedInAs($employee->user)->getJson('/api/v1/notifications'));
        $this->assertCount(1, $data['items'], 'history is back with the membership');
    }

    public function test_the_refusal_needs_no_token_revocation_and_never_leaks_another_users_rows(): void
    {
        $factory = Factory::factory()->create();
        $inactive = $this->employeeOf($factory);
        $inactive->forceFill(['status' => EmployeeStatus::INACTIVE])->save();
        $colleague = $this->employeeOf($factory)->user;
        $theirs = $this->notify($colleague);

        $response = $this->signedInAs($inactive->user)->postJson("/api/v1/notifications/{$theirs->id}/read");

        $this->assertApiError($response, 403);
        $this->assertNull($theirs->fresh()->read_at);
        $this->assertSame(1, $inactive->user->tokens()->count(), 'the token itself is not revoked');
    }
}
