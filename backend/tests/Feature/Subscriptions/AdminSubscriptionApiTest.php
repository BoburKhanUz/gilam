<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\Audit\AuditAction;
use App\Enums\Permission;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** Super Admin subscription API (SUBSCRIPTION_SAAS.md §10, D11). */
class AdminSubscriptionApiTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsSubscriptions, RefreshDatabase;

    private const PLANS = '/api/v1/admin/subscription-plans';

    private function sub(Factory $factory, string $path = ''): string
    {
        return "/api/v1/admin/factories/{$factory->id}/subscription{$path}";
    }

    private function planPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'code' => 'GROWTH',
            'name' => 'Growth',
            'description' => 'For growing factories',
            'price' => 249_000,
            'billing_interval' => 'month',
            'trial_days' => 7,
            'features' => ['analytics' => true, 'exports' => false, 'max_employees' => 5],
        ], $overrides);
    }

    // Plans ─────────────────────────────────────────────────────────────

    public function test_super_admin_creates_a_plan_with_the_full_feature_catalogue(): void
    {
        $plan = $this->assertApiSuccess($this->asSuperAdmin()->postJson(self::PLANS, $this->planPayload()), 201)['plan'];

        $this->assertSame('GROWTH', $plan['code']);
        $this->assertSame(249_000, $plan['price']);
        $this->assertTrue($plan['is_active']);
        $this->assertSame(['analytics' => true, 'exports' => false, 'advanced_reports' => false, 'max_employees' => 5], $plan['features']);
        $this->assertSame(0, $plan['subscriptions_count']);
        $this->assertEquals(['analytics' => true, 'exports' => false, 'advanced_reports' => false, 'max_employees' => 5], SubscriptionPlan::findOrFail($plan['id'])->limits);
        $log = AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_CREATED->value)->sole();
        $this->assertNull($log->factory_id);
    }

    public function test_plan_input_is_validated_against_the_catalogue(): void
    {
        $this->asSuperAdmin();
        $cases = [
            ['features' => ['branches' => 3]],
            ['features' => ['analytics' => 'yes']],
            ['features' => ['analytics' => 1]],
            ['features' => ['max_employees' => -1]],
            ['features' => ['max_employees' => 1.5]],
            ['code' => 'lower'],
            ['code' => 'A'],
            ['price' => -1],
            ['price' => 10.5],
            ['trial_days' => 366],
            ['billing_interval' => 'week'],
            ['is_active' => false],
            ['limits' => ['analytics' => true]],
        ];
        foreach ($cases as $overrides) {
            $this->assertApiError($this->postJson(self::PLANS, $this->planPayload($overrides)), 422);
        }
        $this->assertApiError($this->postJson(self::PLANS, array_diff_key($this->planPayload(), ['features' => 1])), 422);

        SubscriptionPlan::factory()->create(['code' => 'GROWTH']);
        $this->assertApiError($this->postJson(self::PLANS, $this->planPayload()), 422)->assertJsonValidationErrors('code');
        $this->assertSame(1, SubscriptionPlan::where('code', 'GROWTH')->count());
    }

    public function test_updating_merges_features_keeps_the_code_and_existing_price_snapshots(): void
    {
        $plan = $this->planWith(['analytics' => true, 'max_employees' => 3], ['price' => 100_000]);
        $factory = Factory::factory()->create();
        $subscription = $this->subscribe($factory, $plan, SubscriptionStatus::ACTIVE, '+10 days');

        $updated = $this->assertApiSuccess($this->asSuperAdmin()->patchJson(self::PLANS."/{$plan->id}", [
            'price' => 150_000, 'features' => ['exports' => true, 'max_employees' => null],
        ]))['plan'];

        $this->assertSame(150_000, $updated['price']);
        $this->assertSame(['analytics' => true, 'exports' => true, 'advanced_reports' => false, 'max_employees' => null], $updated['features']);
        $this->assertSame(100_000, $subscription->fresh()->price);
        $this->assertSame(1, $updated['subscriptions_count']);
        $this->assertSame(1, AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_UPDATED->value)->count());

        $this->assertApiError($this->patchJson(self::PLANS."/{$plan->id}", ['code' => 'OTHER']), 422);
        // Nothing changed: no second audit entry.
        $this->assertApiSuccess($this->patchJson(self::PLANS."/{$plan->id}", ['price' => 150_000]));
        $this->assertSame(1, AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_UPDATED->value)->count());
    }

    public function test_plans_are_deactivated_and_activated_never_deleted(): void
    {
        $plan = $this->planWith([]);
        $this->asSuperAdmin();

        $this->assertFalse($this->assertApiSuccess($this->postJson(self::PLANS."/{$plan->id}/deactivate"))['plan']['is_active']);
        $this->assertFalse($this->assertApiSuccess($this->postJson(self::PLANS."/{$plan->id}/deactivate"))['plan']['is_active']);
        $this->assertTrue($this->assertApiSuccess($this->postJson(self::PLANS."/{$plan->id}/activate"))['plan']['is_active']);
        $this->assertSame(1, AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_DEACTIVATED->value)->count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_ACTIVATED->value)->count());

        $this->deleteJson(self::PLANS."/{$plan->id}")->assertStatus(405);
        $this->assertApiError($this->getJson(self::PLANS.'/999999'), 404);

        $list = $this->assertApiSuccess($this->getJson(self::PLANS))['plans'];
        $this->assertContains($plan->id, array_column($list, 'id'));
    }

    // Factory subscription ──────────────────────────────────────────────

    public function test_assign_pay_and_cancel_through_the_api(): void
    {
        $factory = Factory::factory()->withoutSubscription()->create();
        $plan = $this->planWith(['exports' => true, 'max_employees' => 2], ['trial_days' => 0, 'price' => 199_000]);
        $this->asSuperAdmin();

        $none = $this->assertApiSuccess($this->getJson($this->sub($factory)));
        $this->assertSame('none', $none['subscription']['state']);
        $this->assertTrue($none['subscription']['read_only']);
        $this->assertSame([], $none['history']);

        $this->assertApiError($this->postJson($this->sub($factory), ['plan_id' => $plan->id]), 422)
            ->assertJsonPath('code', 'subscription_payment_required');
        $this->assertApiError($this->postJson($this->sub($factory), ['plan_id' => $plan->id, 'payment' => []]), 422);
        $this->assertApiError($this->postJson($this->sub($factory), ['plan_id' => $plan->id, 'payment' => ['amount' => 1, 'method' => 'cash', 'recorded_by' => 1]]), 422);

        $assigned = $this->assertApiSuccess($this->postJson($this->sub($factory), [
            'plan_id' => $plan->id, 'payment' => ['amount' => 199_000, 'method' => 'cash', 'reference' => 'R-1', 'notes' => 'Paid at office'],
        ]));
        $this->assertSame('active', $assigned['subscription']['state']);
        $this->assertSame(199_000, $assigned['subscription']['price']);
        $this->assertSame(['used' => 0, 'allowed' => 2], $assigned['usage']['max_employees']);
        $this->assertCount(1, $assigned['payments']);
        $this->assertSame('Paid at office', $assigned['payments'][0]['notes']);
        $this->assertArrayHasKey('recorded_by', $assigned['payments'][0]);
        $this->assertCount(1, $assigned['history']);

        $paid = $this->assertApiSuccess($this->postJson($this->sub($factory, '/payments'), ['amount' => 199_000, 'method' => 'bank_transfer']), 201);
        $this->assertSame('bank_transfer', $paid['payment']['method']);
        $this->assertCount(2, $paid['payments']);
        $this->assertApiError($this->postJson($this->sub($factory, '/payments'), ['amount' => 0, 'method' => 'cash']), 422);
        $this->assertApiError($this->postJson($this->sub($factory, '/payments'), ['amount' => 5, 'method' => 'cash', 'paid_at' => now()->addDay()->toIso8601String()]), 422);
        $this->assertApiError($this->postJson($this->sub($factory, '/payments'), ['amount' => 5, 'method' => 'cash', 'subscription_id' => 1]), 422);

        $cancelled = $this->assertApiSuccess($this->postJson($this->sub($factory, '/cancel'), []));
        $this->assertTrue($cancelled['subscription']['cancel_at_period_end']);
        $this->assertSame('active', $cancelled['subscription']['state']);
        $gone = $this->assertApiSuccess($this->postJson($this->sub($factory, '/cancel'), ['immediately' => true]));
        $this->assertSame('cancelled', $gone['subscription']['state']);
        $this->assertTrue($gone['subscription']['read_only']);
        $this->assertApiError($this->postJson($this->sub($factory, '/cancel'), ['immediately' => true]), 422)->assertJsonPath('code', 'no_live_subscription');

        $this->assertSame(2, SubscriptionPayment::where('factory_id', $factory->id)->count());
        $this->assertApiError($this->getJson('/api/v1/admin/factories/999999/subscription'), 404);
        $this->assertApiError($this->postJson($this->sub($factory), ['plan_id' => 999999]), 422);
    }

    public function test_a_factory_is_created_on_a_paid_plan_with_its_first_payment(): void
    {
        $plan = $this->planWith([], ['trial_days' => 0]);
        $payload = [
            'legal_name' => 'Paid LLC', 'display_name' => 'Paid', 'phone' => '+998712000009',
            'owner' => ['first_name' => 'A', 'last_name' => 'B', 'phone' => '+998901110009', ...$this->validPassword()],
            'subscription_plan_id' => $plan->id,
        ];
        $this->asSuperAdmin();

        $this->assertApiError($this->postJson('/api/v1/admin/factories', $payload), 422)->assertJsonPath('code', 'subscription_payment_required');
        $this->assertSame(0, Factory::where('display_name', 'Paid')->count());

        $factory = $this->assertApiSuccess($this->postJson('/api/v1/admin/factories', [...$payload, 'subscription_payment' => ['amount' => 99_000, 'method' => 'card']]), 201)['factory'];
        $this->assertSame('active', $factory['subscription']['state']);
        $this->assertSame(1, SubscriptionPayment::where('factory_id', $factory['id'])->count());

        $list = $this->assertApiSuccess($this->getJson('/api/v1/admin/factories'))['items'];
        $this->assertSame('active', collect($list)->firstWhere('id', $factory['id'])['subscription']['state']);
    }

    public function test_only_the_super_admin_reaches_the_admin_subscription_api(): void
    {
        $factory = Factory::factory()->create();
        $plan = $this->planWith([]);
        $requests = [
            ['get', self::PLANS], ['post', self::PLANS], ['get', self::PLANS."/{$plan->id}"], ['patch', self::PLANS."/{$plan->id}"],
            ['post', self::PLANS."/{$plan->id}/activate"], ['post', self::PLANS."/{$plan->id}/deactivate"],
            ['get', $this->sub($factory)], ['post', $this->sub($factory)], ['post', $this->sub($factory, '/payments')], ['post', $this->sub($factory, '/cancel')],
        ];
        $callers = [
            'owner' => fn () => $this->asOwnerOf($factory),
            'employee' => fn () => $this->asEmployeeOf($factory, [Permission::SUBSCRIPTION_VIEW, Permission::SUBSCRIPTION_MANAGE]),
            'customer' => fn () => $this->signedInAs($this->customer()),
        ];

        foreach ($callers as $who => $as) {
            foreach ($requests as [$method, $url]) {
                $as();
                $this->assertApiError($this->json($method, $url, []), 403);
            }
        }
        foreach ($requests as [$method, $url]) {
            $this->anonymous();
            $this->assertApiError($this->json($method, $url, []), 401);
        }
        $this->assertSame(0, AuditLog::where('action', 'like', 'subscription%')->count());
    }

    public function test_the_super_admin_has_no_organization_subscription_context(): void
    {
        $this->assertApiError($this->asSuperAdmin()->getJson('/api/v1/organization/subscription'), 403);
    }
}
