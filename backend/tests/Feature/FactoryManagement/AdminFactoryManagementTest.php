<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Enums\FactoryStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class AdminFactoryManagementTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    /** @return array<string, mixed> */
    private ?SubscriptionPlan $plan = null;

    private function payload(array $overrides = []): array
    {
        $this->plan ??= SubscriptionPlan::factory()->create(['trial_days' => 14]);

        return array_replace_recursive([
            'subscription_plan_id' => $this->plan->id,
            'legal_name' => 'Toza Gilam LLC',
            'display_name' => 'Toza Gilam',
            'phone' => '+998 71 200-00-01',
            'email' => 'Info@TozaGilam.uz',
            'city' => 'Tashkent',
            'district' => 'Chilonzor',
            'latitude' => 41.2856,
            'longitude' => 69.2034,
            'accepts_pickup' => true,
            'minimum_order_amount' => 50000,
            'owner' => [
                'first_name' => 'Aziz',
                'last_name' => 'Karimov',
                'phone' => '+998 90 111 22 33',
                'email' => 'Aziz@Example.com',
                'password' => 'Owner1234',
                'password_confirmation' => 'Owner1234',
            ],
        ], $overrides);
    }

    public function test_super_admin_creates_a_factory_together_with_its_owner(): void
    {
        $data = $this->assertApiSuccess($this->asSuperAdmin()->postJson('/api/v1/admin/factories', $this->payload()), 201);

        $this->assertSame('Toza Gilam', $data['factory']['display_name']);
        $this->assertSame('+998712000001', $data['factory']['phone']);
        $this->assertSame('info@tozagilam.uz', $data['factory']['email']);
        $this->assertSame('active', $data['factory']['status']);
        $this->assertSame(50000, $data['factory']['settings']['minimum_order_amount']);
        $this->assertSame('Aziz Karimov', $data['factory']['owner']['name']);
        $this->assertSame('factory_owner', $data['factory']['owner']['role']);
        $this->assertArrayNotHasKey('password', $data['factory']['owner']);

        $owner = User::where('phone', '+998901112233')->sole();
        $this->assertSame(UserRole::FACTORY_OWNER, $owner->role);
        $this->assertSame('aziz@example.com', $owner->email);
        $this->assertTrue(Hash::check('Owner1234', $owner->password));
        $this->assertSame($owner->id, Factory::findOrFail($data['factory']['id'])->owner_id);

        // Decision D1: the factory starts on the chosen plan's trial.
        $this->assertSame('trialing', $data['factory']['subscription']['state']);
        $this->assertSame($this->plan->code, $data['factory']['subscription']['plan']['code']);

        $this->assertEqualsCanonicalizing(
            [AuditAction::FACTORY_CREATED->value, AuditAction::OWNER_CREATED->value, AuditAction::SUBSCRIPTION_ASSIGNED->value],
            AuditLog::where('factory_id', $data['factory']['id'])->pluck('action')->all(),
        );
    }

    public function test_the_new_owner_can_log_in_and_work_in_the_factory(): void
    {
        $data = $this->assertApiSuccess($this->asSuperAdmin()->postJson('/api/v1/admin/factories', $this->payload()), 201);

        $this->anonymous();
        $token = $this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => '+998901112233', 'password' => 'Owner1234']))['token']['access_token'];

        $this->forgetAuthenticatedUser();
        $context = $this->assertApiSuccess($this->withToken($token)->getJson('/api/v1/organization/context'));
        $this->assertSame($data['factory']['id'], $context['factory_id']);
        $this->assertTrue($context['is_owner']);
    }

    public function test_creation_is_atomic_when_the_owner_phone_is_taken(): void
    {
        User::factory()->create(['phone' => '+998901112233']);

        $this->assertApiError($this->asSuperAdmin()->postJson('/api/v1/admin/factories', $this->payload()), 422)
            ->assertJsonValidationErrors(['owner.phone'], 'errors');

        $this->assertSame(0, Factory::count());
    }

    public function test_privileged_fields_are_rejected(): void
    {
        $other = User::factory()->factoryOwner()->create();

        $response = $this->asSuperAdmin()->postJson('/api/v1/admin/factories', $this->payload([
            'owner_id' => $other->id,
            'status' => 'suspended',
            'owner' => ['role' => 'super_admin', 'status' => 'active'],
        ]));

        $this->assertApiError($response, 422)
            ->assertJsonValidationErrors(['owner_id', 'status', 'owner.role', 'owner.status'], 'errors');
        $this->assertSame(0, Factory::count());
    }

    public function test_validation_of_factory_fields(): void
    {
        $response = $this->asSuperAdmin()->postJson('/api/v1/admin/factories', $this->payload([
            'phone' => '12345',
            'latitude' => 95,
            'minimum_order_amount' => 100.5,
            'owner' => ['password_confirmation' => 'different'],
        ]));

        $this->assertApiError($response, 422)
            ->assertJsonValidationErrors(['phone', 'latitude', 'minimum_order_amount', 'owner.password'], 'errors');
    }

    public function test_coordinates_must_come_in_pairs(): void
    {
        $payload = $this->payload();
        unset($payload['longitude']);

        $this->assertApiError($this->asSuperAdmin()->postJson('/api/v1/admin/factories', $payload), 422)
            ->assertJsonValidationErrors(['longitude'], 'errors');
    }

    public function test_list_search_and_filter(): void
    {
        Factory::factory()->create(['display_name' => 'Alpha Wash', 'city' => 'Samarkand']);
        Factory::factory()->create(['display_name' => 'Beta Clean']);
        Factory::factory()->suspended()->create(['display_name' => 'Gamma Suspended']);

        $admin = $this->asSuperAdmin();

        $all = $admin->getJson('/api/v1/admin/factories');
        $this->assertCount(3, $this->assertApiSuccess($all)['items']);
        $all->assertJsonPath('meta.pagination.total', 3);

        $this->assertSame(['Alpha Wash'], array_column($this->assertApiSuccess($admin->getJson('/api/v1/admin/factories?search=samark'))['items'], 'display_name'));
        $this->assertSame(['Gamma Suspended'], array_column($this->assertApiSuccess($admin->getJson('/api/v1/admin/factories?status=suspended'))['items'], 'display_name'));
        $this->assertApiError($admin->getJson('/api/v1/admin/factories?status=deleted'), 422);
    }

    public function test_show_and_update(): void
    {
        $factory = Factory::factory()->create();
        $admin = $this->asSuperAdmin();

        $shown = $this->assertApiSuccess($admin->getJson("/api/v1/admin/factories/{$factory->id}"));
        $this->assertSame($factory->owner_id, $shown['factory']['owner']['id']);
        $this->assertSame(0, $shown['factory']['employees_count']);

        $updated = $this->assertApiSuccess($admin->patchJson("/api/v1/admin/factories/{$factory->id}", [
            'display_name' => 'Renamed', 'accepts_orders' => false,
        ]));
        $this->assertSame('Renamed', $updated['factory']['display_name']);
        $this->assertFalse($updated['factory']['settings']['accepts_orders']);

        $this->assertApiError($admin->patchJson("/api/v1/admin/factories/{$factory->id}", ['owner_id' => 1]), 422);
        $this->assertApiError($admin->getJson('/api/v1/admin/factories/999999'), 404);
    }

    public function test_suspend_and_reactivate_are_audited_and_delete_nothing(): void
    {
        ['factory' => $factory] = $this->factoryWithCatalog();
        $employee = $this->employeeOf($factory);
        $order = $this->newOrder($factory);
        $admin = User::factory()->superAdmin()->create();

        $this->assertApiError($this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$factory->id}/suspend"), 422)
            ->assertJsonValidationErrors(['reason'], 'errors');

        $data = $this->assertApiSuccess($this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$factory->id}/suspend", ['reason' => 'Unpaid subscription']));
        $this->assertSame('suspended', $data['factory']['status']);
        $this->assertSame(FactoryStatus::SUSPENDED, $factory->fresh()->status);

        // Owner and employees lose access; nothing is deleted.
        $this->assertApiError($this->asOwnerOf($factory)->getJson('/api/v1/organization/profile'), 403);
        $this->assertApiError($this->signedInAs($employee->user)->getJson('/api/v1/organization/context'), 403);
        $this->assertNotNull($order->fresh());
        $this->assertNotNull($employee->fresh());

        // Suspending twice is refused.
        $this->assertApiError($this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$factory->id}/suspend", ['reason' => 'again']), 422);

        $this->assertApiSuccess($this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$factory->id}/activate", ['reason' => 'Paid']));
        $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/profile'));

        $logs = AuditLog::where('factory_id', $factory->id)->orderBy('id')->get();
        $this->assertSame([AuditAction::FACTORY_SUSPENDED->value, AuditAction::FACTORY_ACTIVATED->value], $logs->pluck('action')->all());
        $this->assertSame('Unpaid subscription', $logs[0]->metadata['reason']);
        $this->assertSame($admin->id, $logs[0]->actor_id);
    }

    public function test_only_the_super_admin_manages_factories(): void
    {
        $factory = Factory::factory()->create();

        foreach ([$factory->owner, $this->employeeOf($factory)->user, User::factory()->customer()->create()] as $user) {
            $this->assertApiError($this->signedInAs($user)->getJson('/api/v1/admin/factories'), 403);
            $this->assertApiError($this->signedInAs($user)->postJson('/api/v1/admin/factories', $this->payload()), 403);
            $this->assertApiError($this->signedInAs($user)->postJson("/api/v1/admin/factories/{$factory->id}/suspend", ['reason' => 'x x x']), 403);
        }

        $this->assertApiError($this->anonymous()->getJson('/api/v1/admin/factories'), 401);
        $this->assertSame(1, Factory::count());
    }
}
