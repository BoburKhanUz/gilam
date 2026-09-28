<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Orders\AddOrderItem;
use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Service;
use App\Models\User;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/**
 * Sweeps over every Phase 4 organization endpoint: permissions, tenant
 * isolation, factory_id manipulation, suspended factories, privilege escalation.
 */
class FactoryManagementSecurityTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    /** @return list<array{method: string, uri: string}> */
    private function organizationEndpoints(): array
    {
        $endpoints = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/v1/organization/') || $route->uri() === 'api/v1/organization/context') {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $endpoints[] = ['method' => $method, 'uri' => $route->uri()];
            }
        }

        return $endpoints;
    }

    /** @param array<string, int> $ids */
    private function url(string $uri, array $ids): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) $ids[$m[1]], $uri);
    }

    /** @return array<string, int> */
    private function ownRecords(Factory $factory): array
    {
        return [
            'employee' => $this->employeeOf($factory)->id,
            'service' => ServiceFactory::new()->for($factory)->priced(10_000)->create()->id,
            'customer' => FactoryCustomerFactory::new()->for($factory)->create()->id,
            'expense' => ExpenseFactory::new()->for($factory)->create()->id,
            ...$this->orderWithItem($factory),
        ];
    }

    /** @return array{order: int, item: int} */
    private function orderWithItem(Factory $factory): array
    {
        $order = $this->newOrder($factory);
        $service = ServiceFactory::new()->for($factory)->priced(10_000)->create();
        $item = (new AddOrderItem)->handle($order, $service, '2', '2');

        return ['order' => $order->id, 'item' => $item->id];
    }

    /** @return array<string, string> a checksum of every table Phase 4 endpoints write (token last_used_at excluded) */
    private function snapshot(): array
    {
        $state = [];
        foreach (['users', 'factories', 'employees', 'employee_permissions', 'services', 'service_prices', 'factory_customers', 'factory_working_hours', 'media', 'audit_logs',
            'orders', 'order_items', 'order_status_histories', 'payments', 'expenses'] as $table) {
            $state[$table] = md5(json_encode(DB::table($table)->orderBy(DB::raw('1'))->get()));
        }

        return $state;
    }

    public function test_every_endpoint_denies_an_employee_without_permissions_and_changes_nothing(): void
    {
        $this->seedPermissions();
        $factory = Factory::factory()->create();
        $ids = $this->ownRecords($factory);
        $employee = $this->employeeOf($factory);
        $token = $this->tokenFor($employee->user);
        $before = $this->snapshot();

        $endpoints = $this->organizationEndpoints();
        $this->assertGreaterThanOrEqual(35, count($endpoints));

        foreach ($endpoints as ['method' => $method, 'uri' => $uri]) {
            $this->forgetAuthenticatedUser();
            $response = $this->withToken($token)->json($method, $this->url($uri, $ids), ['name' => 'X', 'permissions' => ['orders.view']]);
            $this->assertSame(403, $response->status(), "{$method} {$uri} did not deny: ".$response->getContent());
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_every_endpoint_requires_authentication(): void
    {
        $ids = ['employee' => 1, 'service' => 1, 'customer' => 1, 'order' => 1, 'item' => 1, 'expense' => 1];

        foreach ($this->organizationEndpoints() as ['method' => $method, 'uri' => $uri]) {
            $this->assertSame(401, $this->json($method, $this->url($uri, $ids))->status(), "{$method} {$uri}");
        }
    }

    public function test_every_endpoint_is_closed_to_customers_and_super_admin_has_no_tenant(): void
    {
        $factory = Factory::factory()->create();
        $ids = $this->ownRecords($factory);
        $customer = User::factory()->customer()->create();
        $admin = User::factory()->superAdmin()->create();

        foreach ($this->organizationEndpoints() as ['method' => $method, 'uri' => $uri]) {
            $this->assertSame(403, $this->signedInAs($customer)->json($method, $this->url($uri, $ids))->status(), "customer {$method} {$uri}");
            $this->assertSame(403, $this->signedInAs($admin)->json($method, $this->url($uri, $ids))->status(), "admin {$method} {$uri}");
        }
    }

    public function test_a_suspended_factory_locks_out_its_owner_and_fully_permitted_employees(): void
    {
        $factory = Factory::factory()->create();
        $ids = $this->ownRecords($factory);
        $employee = $this->employeeOf($factory, Permission::cases());
        $factory->forceFill(['status' => 'suspended'])->save();
        $before = $this->snapshot();

        foreach ($this->organizationEndpoints() as ['method' => $method, 'uri' => $uri]) {
            foreach ([$factory->owner, $employee->user] as $user) {
                $status = $this->signedInAs($user)->json($method, $this->url($uri, $ids), ['name' => 'X'])->status();
                $this->assertSame(403, $status, "{$method} {$uri}");
            }
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_foreign_record_ids_are_404_on_every_endpoint_for_owner_and_employee(): void
    {
        $factory = Factory::factory()->create();
        $foreign = $this->ownRecords(Factory::factory()->create());
        $employee = $this->employeeOf($factory, Permission::cases());
        $before = $this->snapshot();
        $checked = 0;

        foreach ($this->organizationEndpoints() as ['method' => $method, 'uri' => $uri]) {
            if (! str_contains($uri, '{')) {
                continue;
            }

            foreach ([$factory->owner, $employee->user] as $user) {
                $status = $this->signedInAs($user)->json($method, $this->url($uri, $foreign), ['name' => 'X', 'amount' => 1, 'permissions' => []])->status();
                // Owner-only employee routes may deny an employee before binding matters: both hide the record.
                $this->assertContains($status, $user->is($factory->owner) ? [404] : [403, 404], "{$method} {$uri}");
                $checked++;
            }
        }

        $this->assertGreaterThan(30, $checked);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_client_supplied_factory_id_is_ignored_everywhere_it_is_not_rejected(): void
    {
        $factory = Factory::factory()->create(['display_name' => 'Mine']);
        $other = Factory::factory()->create(['display_name' => 'Theirs']);
        FactoryCustomerFactory::new()->for($other)->create();

        $owner = $this->asOwnerOf($factory);

        $this->assertSame('Mine', $this->assertApiSuccess($owner->getJson("/api/v1/organization/profile?factory_id={$other->id}"))['factory']['display_name']);
        $this->assertSame('Mine', $this->assertApiSuccess($owner->withHeader('X-Factory-Id', (string) $other->id)->getJson('/api/v1/organization/profile'))['factory']['display_name']);
        $this->assertSame([], $this->assertApiSuccess($owner->getJson("/api/v1/organization/customers?factory_id={$other->id}"))['items']);

        foreach ([
            ['POST', '/api/v1/organization/customers', ['name' => 'A B', 'phone' => '+998901112233']],
            ['POST', '/api/v1/organization/services', ['name' => 'Wash', 'kind' => 'main', 'pricing_unit' => 'sqm']],
            ['POST', '/api/v1/organization/employees', ['first_name' => 'A', 'last_name' => 'B', 'phone' => '+998901112244', ...$this->validPassword()]],
            ['PATCH', '/api/v1/organization/profile', ['display_name' => 'X']],
            ['PATCH', '/api/v1/organization/settings', ['accepts_orders' => false]],
            ['POST', '/api/v1/organization/expenses', ['category' => 'rent', 'amount' => 1_000, 'spent_on' => '2026-01-01']],
        ] as [$method, $uri, $body]) {
            $this->assertSame(422, $this->asOwnerOf($factory)->json($method, $uri, [...$body, 'factory_id' => $other->id])->status(), "{$method} {$uri}");
        }

        $this->assertSame(0, FactoryCustomer::withoutGlobalScopes()->where('factory_id', $other->id)->where('phone', '+998901112233')->count());
        $this->assertSame(0, Service::withoutGlobalScopes()->where('factory_id', $other->id)->count());
        $this->assertSame(0, Employee::withoutGlobalScopes()->where('factory_id', $other->id)->count());
        $this->assertSame(0, Expense::withoutGlobalScopes()->count());
        $this->assertSame('Theirs', $other->fresh()->display_name);
    }

    public function test_mass_assignment_cannot_set_privileged_columns(): void
    {
        $user = new User(['role' => 'super_admin', 'status' => 'suspended', 'name' => 'n']);
        $this->assertNull($user->getAttributes()['role'] ?? null);

        $factory = new Factory(['owner_id' => 1, 'status' => 'suspended', 'created_by' => 1, 'display_name' => 'd']);
        $this->assertArrayNotHasKey('owner_id', $factory->getAttributes());
        $this->assertSame('active', $factory->getAttributes()['status']);

        $employee = new Employee(['factory_id' => 1, 'user_id' => 1, 'status' => 'inactive', 'created_by' => 1]);
        $this->assertSame(['status' => 'active'], $employee->getAttributes());

        $customer = new FactoryCustomer(['factory_id' => 1, 'user_id' => 1, 'created_by' => 1, 'name' => 'n',
            'status' => 'blocked', 'source' => 'app', 'blocked_at' => now()]);
        $this->assertSame('n', $customer->getAttributes()['name']);
        $this->assertSame('active', $customer->getAttributes()['status']);
        $this->assertSame('manual', $customer->getAttributes()['source']);
        foreach (['factory_id', 'user_id', 'created_by', 'blocked_at'] as $privileged) {
            $this->assertArrayNotHasKey($privileged, $customer->getAttributes());
        }

        $expense = new Expense(['factory_id' => 1, 'created_by' => 1, 'updated_by' => 1, 'deleted_by' => 1, 'deleted_at' => now(), 'amount' => 5]);
        $this->assertSame(['amount' => 5], $expense->getAttributes());

        $service = new Service(['factory_id' => 1, 'created_by' => 1, 'name' => 'n']);
        $this->assertArrayNotHasKey('factory_id', $service->getAttributes());
    }

    public function test_an_employee_cannot_escalate_their_own_access(): void
    {
        $this->seedPermissions();
        $factory = Factory::factory()->create();
        $employee = $this->employeeOf($factory, [Permission::EMPLOYEES_VIEW, Permission::SETTINGS_MANAGE, Permission::FACTORY_MANAGE]);
        $api = $this->signedInAs($employee->user);

        $this->assertApiError($api->putJson("/api/v1/organization/employees/{$employee->id}/permissions", ['permissions' => array_map(fn ($p) => $p->value, Permission::cases())]), 403);
        $this->assertApiError($api->postJson("/api/v1/organization/employees/{$employee->id}/activate"), 403);
        $this->assertApiError($api->patchJson("/api/v1/organization/employees/{$employee->id}", ['position' => 'Owner']), 403);
        $this->assertApiError($api->patchJson('/api/v1/organization/profile', ['owner_id' => $employee->user_id]), 422);
        $this->assertApiError($api->getJson('/api/v1/admin/factories'), 403);
        $this->assertApiError($api->patchJson("/api/v1/admin/factory-owners/{$factory->owner_id}", ['phone' => $employee->user->phone]), 403);

        $this->assertSame($factory->owner_id, $factory->fresh()->owner_id);
        $this->assertSame(3, $employee->permissions()->count());
    }
}
