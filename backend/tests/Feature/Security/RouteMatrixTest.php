<?php

namespace Tests\Feature\Security;

use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationType;
use App\Enums\Permission;
use App\Models\District;
use App\Models\Factory;
use App\Models\Region;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserNotification;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Phase 14, D12 (F12): the whole route table × role × tenant, built from
 * the registered routes — a new route without its guards, or one that
 * reaches another tenant's or user's record, fails here automatically.
 */
class RouteMatrixTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    /** Surface → the guards every route in it must declare. */
    private const GUARDS = [
        // Phase 16b: and two-factor authentication when it is required.
        'admin' => ['auth:sanctum', 'active', 'role:super_admin', 'two-factor'],
        'organization' => ['auth:sanctum', 'active', 'role:factory_owner,employee', 'tenant', 'writable'],
        'customer' => ['auth:sanctum', 'active', 'role:customer'],
        'personal' => ['auth:sanctum', 'active', 'role:customer,factory_owner,employee', 'member'],
        // Phase 16b: managing one's own two-factor authentication (without
        // `two-factor`, so a Super Admin who must set it up can).
        'two-factor' => ['auth:sanctum', 'active', 'role:super_admin'],
        'session' => ['auth:sanctum', 'active'],
        'public' => [],
    ];

    private const PUBLIC = ['POST api/v1/auth/login', 'POST api/v1/auth/register', 'POST api/v1/auth/two-factor/challenge',
        'POST api/v1/auth/sms/start', 'POST api/v1/auth/sms/verify',
        'POST api/v1/auth/telegram/start', 'POST api/v1/auth/telegram/verify', 'POST api/v1/auth/telegram/webhook', 'GET api/v1/factories',
        'GET api/v1/factories/nearby', 'GET api/v1/factories/{factory}', 'POST api/v1/factories/{factory}/estimate', 'GET api/v1/regions'];

    /** Valid bodies where a Form Request validates before the controller resolves the record by hand. */
    private const BODIES = ['POST api/v1/customer/orders/{order}/cancel' => ['reason' => 'Changed my mind'],
        'POST api/v1/customer/orders/{order}/review' => ['rating' => 5]];

    /** Well-formed ids that exist nowhere (refusals must not differ from existing ids). */
    private const UNKNOWN = ['order' => 999999999, 'item' => 999999999, 'customer' => 999999999, 'service' => 999999999,
        'employee' => 999999999, 'expense' => 999999999, 'address' => 999999999, 'notification' => '00000000-0000-4000-8000-000000000000',
        'factory' => 999999999, 'owner' => 999999999, 'plan' => 999999999, 'region' => 999999999, 'district' => 999999999];

    /** Tables snapshotted around cross-tenant attempts (everything a write could touch). */
    private const EXCLUDED_TABLES = ['migrations', 'personal_access_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens'];

    private Factory $mine;

    private Factory $theirs;

    private User $myCustomer;

    /** @var array<string, int|string> the other tenant's / user's ids, by route parameter */
    private array $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->mine = Factory::factory()->create();

        $catalog = $this->factoryWithCatalog();
        $this->theirs = $catalog['factory'];
        $theirCustomer = $this->customer();
        $order = $this->manualOrder($catalog, FactoryCustomerFactory::new()->for($this->theirs)->forUser($theirCustomer)->create());
        $this->app->make(NotificationPublisher::class)->publish(NotificationType::ORDER_READY, ['order_id' => $order->id],
            $this->theirs->id, 'matrix', [$theirCustomer, $this->theirs->owner]);
        $this->myCustomer = $this->customer();

        $this->foreign = [
            'order' => $order->id,
            'item' => $order->items()->value('id'),
            'customer' => $order->factory_customer_id,
            'service' => $catalog['wash']->id,
            'employee' => $this->employeeOf($this->theirs)->id,
            'expense' => ExpenseFactory::new()->for($this->theirs)->create()->id,
            'address' => $this->addressOf($theirCustomer)->id,
            'notification' => UserNotification::query()->for($theirCustomer)->value('id'),
            'factory' => $this->theirs->id,
            'owner' => $this->theirs->owner_id,
            'plan' => SubscriptionPlan::query()->value('id'),
            'region' => Region::query()->value('id'),
            'district' => District::query()->value('id'),
        ];
    }

    /** @return list<Route> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => in_array('api', $route->gatherMiddleware(), true)));
    }

    private function key(Route $route): string
    {
        return $route->methods()[0].' '.$route->uri();
    }

    private function surface(Route $route): string
    {
        return match (true) {
            in_array($this->key($route), self::PUBLIC, true) => 'public',
            str_starts_with($route->uri(), 'api/v1/admin/') => 'admin',
            str_starts_with($route->uri(), 'api/v1/organization/') => 'organization',
            str_starts_with($route->uri(), 'api/v1/customer/') => 'customer',
            in_array(explode('/', $route->uri())[2], ['notifications', 'devices'], true) => 'personal',
            str_starts_with($route->uri(), 'api/v1/auth/two-factor') => 'two-factor',
            str_starts_with($route->uri(), 'api/v1/auth/') => 'session',
            default => 'unknown',
        };
    }

    /** @param array<string, int|string> $ids */
    private function uri(Route $route, array $ids): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($ids[$m[1]] ?? 1), $route->uri());
    }

    /** The route's own permission, or one of the alternatives its ability declares (Permission::composites()). */
    private function opens(Permission $permission, Route $route): bool
    {
        $abilities = $this->permissionsOf($route);

        return $abilities === [$permission->value]
            || (count($abilities) === 1 && in_array($permission, Permission::composites()[$abilities[0]] ?? [], true));
    }

    /** @return list<string> */
    private function permissionsOf(Route $route): array
    {
        return array_values(array_map(fn (string $m) => substr($m, 4),
            array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'can:'))));
    }

    /** @return array<string, string> table → serialized content */
    private function snapshot(): array
    {
        $tables = array_diff(array_column(DB::select("select tablename from pg_tables where schemaname = 'public'"), 'tablename'), self::EXCLUDED_TABLES);
        $snapshot = [];
        foreach ($tables as $table) {
            $snapshot[$table] = json_encode(DB::table($table)->get()->sortBy(fn ($row) => json_encode($row))->values());
        }

        return $snapshot;
    }

    public function test_every_route_belongs_to_a_surface_and_declares_its_guards(): void
    {
        $routes = $this->apiRoutes();
        $this->assertCount(160, $routes, 'a route was added or removed: classify it here and in the audit');

        foreach ($routes as $route) {
            $surface = $this->surface($route);
            $this->assertNotSame('unknown', $surface, "{$this->key($route)} belongs to no surface");
            foreach (self::GUARDS[$surface] as $guard) {
                $this->assertContains($guard, $route->gatherMiddleware(), "{$this->key($route)} ({$surface}) lacks {$guard}");
            }
            if ($surface === 'organization' && $route->uri() !== 'api/v1/organization/context') {
                $this->assertNotEmpty($this->permissionsOf($route), "{$this->key($route)} names its permission");
                foreach ($this->permissionsOf($route) as $permission) {
                    // A permission, or an ability declared as any one of several (Permission::composites()).
                    $this->assertTrue(Permission::tryFrom($permission) !== null || array_key_exists($permission, Permission::composites()),
                        "{$this->key($route)}: {$permission}");
                }
            }
            if ($surface === 'public') {
                $this->assertNotContains('auth:sanctum', $route->gatherMiddleware(), $this->key($route));
            }
        }

        // Every API route (public ones included) is under the general limiter.
        $this->assertContains('throttle:api', app('router')->getMiddlewareGroups()['api']);
    }

    /** One request with the general per-user / per-IP limiter reset (the matrix sends hundreds). */
    private function send(Route $route, ?string $method = null, ?array $ids = null): TestResponse
    {
        app('cache')->store()->flush();

        return $this->json($method ?? $route->methods()[0], $this->uri($route, $ids ?? $this->foreign), self::BODIES[$this->key($route)] ?? []);
    }

    public function test_anonymous_callers_are_refused_every_non_public_route(): void
    {
        $this->anonymous();
        foreach ($this->apiRoutes() as $route) {
            if ($this->surface($route) === 'public') {
                continue;
            }
            $response = $this->send($route);
            $this->assertSame(401, $response->status(), $this->key($route));
        }
    }

    public function test_suspended_accounts_are_refused_everywhere_they_would_otherwise_reach(): void
    {
        $users = [
            'customer' => $this->customer(), 'owner' => $this->mine->owner, 'employee' => $this->employeeOf($this->mine)->user,
            'super admin' => User::factory()->superAdmin()->create(),
        ];
        foreach ($users as $who => $user) {
            $token = $this->tokenFor($user);
            $user->forceFill(['status' => 'suspended'])->save();
            $this->forgetAuthenticatedUser();
            $this->withToken($token);
            foreach ($this->apiRoutes() as $route) {
                if ($this->surface($route) !== 'public') {
                    $this->assertSame(403, $this->send($route)->status(), "{$who}: {$this->key($route)}");
                    $this->assertSame(403, $this->send($route, ids: self::UNKNOWN)->status(), "{$who}: {$this->key($route)} (unknown ids)");
                }
            }
        }
    }

    public function test_every_role_is_refused_outside_its_surfaces(): void
    {
        $refused = [
            'customer' => [$this->myCustomer, ['admin', 'organization', 'two-factor']],
            'owner' => [$this->mine->owner, ['admin', 'customer', 'two-factor']],
            'employee' => [$this->employeeOf($this->mine, Permission::cases())->user, ['admin', 'customer', 'two-factor']],
            'super admin' => [User::factory()->superAdmin()->create(), ['organization', 'customer', 'personal']],
        ];
        $before = $this->snapshot();

        foreach ($refused as $who => [$user, $surfaces]) {
            $this->signedInAs($user);
            foreach ($this->apiRoutes() as $route) {
                if (in_array($this->surface($route), $surfaces, true)) {
                    // Existing or not, the id makes no difference: no existence oracle across surfaces.
                    $this->assertSame(403, $this->send($route)->status(), "{$who}: {$this->key($route)}");
                    $this->assertSame(403, $this->send($route, ids: self::UNKNOWN)->status(), "{$who}: {$this->key($route)} (unknown ids)");
                }
            }
        }

        $this->assertSame($before, $this->snapshot(), 'refused requests changed nothing');
    }

    public function test_every_organization_route_with_an_id_hides_another_factorys_records(): void
    {
        $routes = array_filter($this->apiRoutes(), fn (Route $route) => $this->surface($route) === 'organization' && $route->parameterNames() !== []);
        $this->assertCount(46, $routes);
        $actors = ['owner' => $this->mine->owner, 'employee with every permission' => $this->employeeOf($this->mine, Permission::cases())->user];
        $before = $this->snapshot();

        foreach ($actors as $who => $user) {
            $this->signedInAs($user);
            foreach ($routes as $route) {
                $response = $this->send($route);
                $this->assertSame(404, $response->status(), "{$who}: {$this->key($route)} with the other factory's ids");
            }
        }

        $this->assertSame($before, $this->snapshot(), 'nothing of the other factory changed');
    }

    public function test_the_same_routes_work_with_own_ids_so_the_404s_are_isolation(): void
    {
        $this->asOwnerOf($this->theirs);
        foreach ($this->apiRoutes() as $route) {
            if ($this->surface($route) === 'organization' && $route->parameterNames() !== [] && $route->methods()[0] === 'GET') {
                $this->assertSame(200, $this->send($route, 'GET')->status(), "own factory: {$this->key($route)}");
            }
        }
    }

    public function test_every_customer_route_with_a_record_id_hides_another_customers_records(): void
    {
        $routes = array_filter($this->apiRoutes(), fn (Route $route) => in_array($this->surface($route), ['customer', 'personal'], true)
            && array_intersect($route->parameterNames(), ['order', 'address', 'notification']) !== []);
        $this->assertCount(10, $routes);
        $before = $this->snapshot();

        $this->signedInAs($this->myCustomer);
        foreach ($routes as $route) {
            $response = $this->send($route);
            $this->assertSame(404, $response->status(), "customer: {$this->key($route)} with another customer's ids");
        }
        $this->asOwnerOf($this->mine);
        $this->assertSame(404, $this->postJson("/api/v1/notifications/{$this->foreign['notification']}/read")->status(), 'staff: another user\'s notification');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_employee_without_permissions_is_refused_every_organization_route_but_context(): void
    {
        $this->signedInAs($this->employeeOf($this->theirs)->user);
        $before = $this->snapshot();

        foreach ($this->apiRoutes() as $route) {
            if ($this->surface($route) !== 'organization') {
                continue;
            }
            $status = $this->send($route)->status();
            $this->assertSame($route->uri() === 'api/v1/organization/context' ? 200 : 403, $status, $this->key($route));
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_each_permission_opens_only_its_own_routes(): void
    {
        $routes = array_filter($this->apiRoutes(), fn (Route $route) => $this->surface($route) === 'organization' && $this->permissionsOf($route) !== []);

        foreach (Permission::cases() as $permission) {
            if ($permission->isOwnerOnly()) {
                continue;
            }
            $this->asEmployeeOf($this->theirs, [$permission]);
            foreach ($routes as $route) {
                if ($route->methods()[0] !== 'GET' || $this->opens($permission, $route)) {
                    continue;
                }
                $status = $this->send($route, 'GET')->status();
                $this->assertSame(403, $status, "{$permission->value} must not open {$this->key($route)}");
            }
        }
    }

    public function test_owner_only_routes_refuse_an_employee_holding_every_permission(): void
    {
        $this->signedInAs($this->employeeOf($this->theirs, Permission::cases())->user);
        $ownerOnly = array_filter($this->apiRoutes(), fn (Route $route) => $this->surface($route) === 'organization'
            && array_filter($this->permissionsOf($route), fn (string $p) => Permission::tryFrom($p)?->isOwnerOnly() === true) !== []);
        $this->assertGreaterThanOrEqual(8, count($ownerOnly));
        $before = $this->snapshot();

        foreach ($ownerOnly as $route) {
            $this->assertSame(403, $this->send($route)->status(), $this->key($route));
        }

        $this->assertSame($before, $this->snapshot());
    }
}
