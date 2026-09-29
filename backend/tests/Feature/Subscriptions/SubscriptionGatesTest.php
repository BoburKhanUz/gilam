<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\Orders\AddOrderItem;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\SubscriptionStatus;
use App\Models\Factory;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * Subscription gates on the organization API (SUBSCRIPTION_SAAS.md §9,
 * decisions D3, D5, D9): read-only, plan features, gate order.
 */
class SubscriptionGatesTest extends TestCase
{
    use ActsInOrganization, BuildsSubscriptions, RefreshDatabase;

    /** POST routes that store nothing and stay open when read-only. */
    private const NON_MUTATING = ['api/v1/organization/pricing/preview', 'api/v1/organization/orders/{order}/calculation/preview'];

    /** @return list<array{method: string, uri: string}> */
    private function endpoints(bool $writes): array
    {
        $endpoints = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/v1/organization/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (($method !== 'GET') === $writes) {
                    $endpoints[] = ['method' => $method, 'uri' => $route->uri()];
                }
            }
        }

        return $endpoints;
    }

    /** @return array<string, int> */
    private function ownRecords(Factory $factory): array
    {
        $order = $this->newOrder($factory);
        $service = ServiceFactory::new()->for($factory)->priced(10_000)->create();

        return [
            'employee' => $this->employeeOf($factory)->id,
            'service' => $service->id,
            'customer' => FactoryCustomerFactory::new()->for($factory)->create()->id,
            'expense' => ExpenseFactory::new()->for($factory)->create()->id,
            'order' => $order->id,
            'item' => (new AddOrderItem)->handle($order, $service, '2', '2')->id,
        ];
    }

    private function url(string $uri, array $ids): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) $ids[$m[1]], $uri);
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $state = [];
        foreach (['users', 'factories', 'employees', 'employee_permissions', 'services', 'service_prices', 'factory_customers', 'factory_working_hours',
            'media', 'audit_logs', 'orders', 'order_items', 'order_status_histories', 'payments', 'expenses', 'subscriptions'] as $table) {
            $state[$table] = md5(json_encode(DB::table($table)->orderBy(DB::raw('1'))->get()));
        }

        return $state;
    }

    // Read-only ─────────────────────────────────────────────────────────

    public function test_every_write_of_an_expired_factory_is_refused_and_changes_nothing(): void
    {
        $factory = Factory::factory()->create();
        $ids = $this->ownRecords($factory);
        $this->expire($factory);
        $token = $this->tokenFor($factory->owner);
        $before = $this->snapshot();

        $writes = $this->endpoints(writes: true);
        $this->assertGreaterThanOrEqual(40, count($writes));

        foreach ($writes as ['method' => $method, 'uri' => $uri]) {
            $this->forgetAuthenticatedUser();
            $response = $this->withToken($token)->json($method, $this->url($uri, $ids), ['name' => 'X', 'items' => [['service_id' => $ids['service'], 'length' => '2', 'width' => '2']]]);

            if (in_array($uri, self::NON_MUTATING, true)) {
                $this->assertNotSame('subscription_read_only', $response->json('code'), "{$method} {$uri} computes only and stays open");
                $this->assertContains($response->status(), [200, 422], "{$method} {$uri}");

                continue;
            }
            $this->assertSame(403, $response->status(), "{$method} {$uri} was not refused: ".$response->getContent());
            $this->assertSame('subscription_read_only', $response->json('code'), "{$method} {$uri}");
            $this->assertFalse($response->json('success'));
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_every_read_of_an_expired_factory_keeps_working(): void
    {
        $factory = Factory::factory()->create();
        $ids = $this->ownRecords($factory);
        $this->expire($factory);
        $token = $this->tokenFor($factory->owner);

        foreach ($this->endpoints(writes: false) as ['uri' => $uri]) {
            $this->forgetAuthenticatedUser();
            $response = $this->withToken($token)->getJson($this->url($uri, $ids));
            $this->assertSame(200, $response->getStatusCode(), "GET {$uri}: ".substr((string) $response->getContent(), 0, 300));
        }
    }

    public function test_a_factory_without_subscription_and_a_cancelled_one_are_read_only_too(): void
    {
        $none = Factory::factory()->withoutSubscription()->create();
        $cancelled = Factory::factory()->create();
        $this->subscribe($cancelled, $this->allFeatures(), SubscriptionStatus::CANCELLED, '+10 days');

        foreach ([$none, $cancelled] as $factory) {
            $this->assertApiError($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['accepts_orders' => false]), 403)
                ->assertJsonPath('code', 'subscription_read_only');
            $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/settings'));
        }
    }

    public function test_in_grace_the_factory_keeps_writing_and_sees_the_grace_end(): void
    {
        $factory = Factory::factory()->create();
        $this->pastDue($factory);

        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['accepts_orders' => false]));
        $context = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/context'));
        $this->assertSame('past_due', $context['subscription']['state']);
        $this->assertFalse($context['subscription']['read_only']);
        $this->assertNotNull($context['subscription']['grace_ends_at']);
    }

    public function test_the_grace_period_follows_the_configured_days(): void
    {
        $factory = Factory::factory()->create();
        $this->subscribe($factory, $this->allFeatures(), SubscriptionStatus::ACTIVE, '-3 days', '-1 month');

        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['accepts_orders' => false]));

        config(['platform.subscriptions.grace_days' => 2]);
        $this->assertApiError($this->asOwnerOf($factory)->patchJson('/api/v1/organization/settings', ['accepts_orders' => true]), 403)
            ->assertJsonPath('code', 'subscription_read_only');
        $this->assertSame('expired', $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/context'))['subscription']['state']);
    }

    public function test_permission_and_tenant_are_checked_before_the_subscription(): void
    {
        $this->seedPermissions();
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();
        $foreignOrder = $this->newOrder($other);
        $this->expire($factory);

        // No permission: the permission refusal, not the subscription one.
        $response = $this->asEmployeeOf($factory)->postJson('/api/v1/organization/customers', ['name' => 'X', 'phone' => '+998901234500']);
        $this->assertApiError($response, 403);
        $this->assertNull($response->json('code'));

        // Another factory's record: 404, whatever the subscription.
        $this->assertApiError($this->asOwnerOf($factory)->patchJson("/api/v1/organization/orders/{$foreignOrder->id}", ['customer_note' => 'x']), 404);
    }

    // Features ──────────────────────────────────────────────────────────

    public function test_analytics_needs_the_analytics_feature(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['analytics' => false, 'exports' => true]);

        foreach (['trend', 'services', 'customers'] as $path) {
            $this->assertApiError($this->asOwnerOf($factory)->getJson("/api/v1/organization/analytics/{$path}"), 403)
                ->assertJsonPath('code', 'feature_not_in_plan')
                ->assertJsonPath('feature', 'analytics');
        }

        $this->onPlan($factory, ['analytics' => true]);
        $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/analytics/trend'));
    }

    public function test_a_missing_permission_is_reported_before_a_missing_feature(): void
    {
        $this->seedPermissions();
        $factory = Factory::factory()->create();
        $this->onPlan($factory, []);

        $response = $this->asEmployeeOf($factory, [Permission::REPORTS_VIEW])->getJson('/api/v1/organization/analytics/trend');
        $this->assertApiError($response, 403);
        $this->assertNull($response->json('code'));

        $response = $this->asEmployeeOf($factory, [Permission::ANALYTICS_VIEW])->getJson('/api/v1/organization/analytics/trend');
        $this->assertApiError($response, 403)->assertJsonPath('code', 'feature_not_in_plan');
    }

    public function test_an_expired_plan_keeps_its_features_readable(): void
    {
        $factory = Factory::factory()->create();
        $this->expire($factory, $this->planWith(['analytics' => true, 'exports' => true]));

        $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/analytics/trend'));
        $this->asOwnerOf($factory)->get('/api/v1/organization/exports/payments')->assertOk();
    }

    public function test_advanced_report_periods_need_the_advanced_reports_feature(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['advanced_reports' => false]);
        $url = '/api/v1/organization/dashboard?';

        foreach (['', 'period=today', 'period=week', 'period=month', 'period=custom&from=2026-09-01&to=2026-10-01', 'from=2026-09-01&to=2026-10-01'] as $query) {
            $this->assertApiSuccess($this->asOwnerOf($factory)->getJson($url.$query));
        }
        foreach (['period=quarter', 'period=year', 'period=custom&from=2026-09-01&to=2026-10-02', 'from=2026-01-01&to=2026-12-31'] as $query) {
            $this->assertApiError($this->asOwnerOf($factory)->getJson($url.$query), 403)
                ->assertJsonPath('code', 'feature_not_in_plan')
                ->assertJsonPath('feature', 'advanced_reports');
        }

        $this->onPlan($factory, ['advanced_reports' => true]);
        $this->assertApiSuccess($this->asOwnerOf($factory)->getJson($url.'period=year'));
    }

    // Context and subscription screen ────────────────────────────────────

    public function test_every_member_gets_the_subscription_summary_in_the_context_without_prices(): void
    {
        $factory = Factory::factory()->create();
        $this->onPlan($factory, ['analytics' => true, 'max_employees' => 4]);

        $context = $this->assertApiSuccess($this->asEmployeeOf($factory)->getJson('/api/v1/organization/context'));

        $this->assertSame('active', $context['subscription']['state']);
        $this->assertFalse($context['subscription']['read_only']);
        $this->assertTrue($context['subscription']['features']['analytics']);
        $this->assertFalse($context['subscription']['features']['exports']);
        $this->assertSame(['max_employees' => 4], $context['subscription']['limits']);
        $this->assertArrayNotHasKey('price', $context['subscription']);
    }

    public function test_the_subscription_screen_needs_subscription_view_and_shows_only_this_factory(): void
    {
        $this->seedPermissions();
        $factory = Factory::factory()->create();
        $other = Factory::factory()->create();
        $mine = $this->onPlan($factory, ['max_employees' => 3]);
        $theirs = $this->onPlan($other, []);
        $admin = User::factory()->superAdmin()->create();
        foreach ([[$factory, $mine, 111_000], [$other, $theirs, 222_000]] as [$f, $s, $amount]) {
            (new SubscriptionPayment)->forceFill([
                'factory_id' => $f->id, 'subscription_id' => $s->id, 'amount' => $amount, 'method' => PaymentMethod::CASH,
                'paid_at' => now(), 'period_starts_at' => now(), 'period_ends_at' => now()->addMonth(), 'recorded_by' => $admin->id, 'notes' => 'internal note',
            ])->save();
        }
        $this->employeeOf($factory);
        $this->employeeOf($factory)->delete();

        $this->assertApiError($this->asEmployeeOf($factory)->getJson('/api/v1/organization/subscription'), 403);

        $data = $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SUBSCRIPTION_VIEW])->getJson('/api/v1/organization/subscription'));
        $this->assertSame('active', $data['subscription']['state']);
        $this->assertSame($mine->price, $data['subscription']['price']);
        // employeeOf() above plus the two signed-in employees; the deleted one does not count.
        $this->assertSame(['used' => 3, 'allowed' => 3], $data['usage']['max_employees']);
        $this->assertSame([111_000], array_column($data['payments'], 'amount'));
        $this->assertArrayNotHasKey('recorded_by', $data['payments'][0]);
        $this->assertArrayNotHasKey('notes', $data['payments'][0]);
        $this->assertArrayNotHasKey('history', $data);
        $this->assertStringNotContainsString('internal note', json_encode($data));
    }

    public function test_entitlements_are_resolved_once_per_request(): void
    {
        $factory = Factory::factory()->create();
        $token = $this->tokenFor($factory->owner);
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            if (str_contains($q->sql, 'from "subscriptions"')) {
                $queries[] = $q->sql;
            }
        });

        // The read-only gate and the employee limit both ask; the database is asked once.
        $this->withToken($token)->postJson('/api/v1/organization/employees', [
            'first_name' => 'A', 'last_name' => 'B', 'phone' => '+998901234599', ...$this->validPassword(),
        ])->assertCreated();

        $this->assertCount(1, $queries, implode("\n", $queries));
    }
}
