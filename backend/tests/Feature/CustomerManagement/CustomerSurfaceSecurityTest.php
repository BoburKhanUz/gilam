<?php

namespace Tests\Feature\CustomerManagement;

use App\Models\Factory;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

/** Sweeps over every customer/* endpoint: authentication, role, suspension, IDOR. */
class CustomerSurfaceSecurityTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    /** @return list<array{method: string, uri: string}> */
    private function customerEndpoints(): array
    {
        $endpoints = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (str_starts_with($route->uri(), 'api/v1/customer/')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $endpoints[] = ['method' => $method, 'uri' => $route->uri()];
                }
            }
        }

        return $endpoints;
    }

    private function url(string $uri, int $addressId, int $orderId = 1, int $factoryId = 1): string
    {
        return '/'.str_replace(['{address}', '{order}', '{factory}', '{district}'], [(string) $addressId, (string) $orderId, (string) $factoryId, '1'], $uri);
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $state = [];
        foreach (['users', 'customer_profiles', 'customer_addresses', 'media', 'audit_logs', 'factory_customers', 'orders', 'order_items', 'order_status_histories'] as $table) {
            $state[$table] = md5(json_encode(DB::table($table)->orderBy('id')->get()));
        }

        return $state;
    }

    public function test_the_customer_surface_is_what_was_designed(): void
    {
        $this->assertCount(21, $this->customerEndpoints());

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/customer/')) {
                foreach (['auth:sanctum', 'active', 'role:customer'] as $middleware) {
                    $this->assertContains($middleware, $route->gatherMiddleware(), $route->uri());
                }
            }
        }
    }

    public function test_every_endpoint_requires_a_token(): void
    {
        foreach ($this->customerEndpoints() as ['method' => $method, 'uri' => $uri]) {
            $this->assertSame(401, $this->anonymous()->json($method, $this->url($uri, 1))->status(), "{$method} {$uri}");
        }
    }

    public function test_every_endpoint_refuses_staff_and_super_admin_without_side_effects(): void
    {
        $customer = $this->customer();
        $address = $this->addressOf($customer, default: true);
        $factory = Factory::factory()->create();
        $before = $this->snapshot();

        foreach ([$factory->owner, $this->employeeOf($factory)->user, User::factory()->superAdmin()->create()] as $user) {
            $before = $this->snapshot();
            foreach ($this->customerEndpoints() as ['method' => $method, 'uri' => $uri]) {
                $status = $this->signedInAs($user)->json($method, $this->url($uri, $address->id), ['title' => 'X', 'name' => 'X Y'])->status();
                $this->assertSame(403, $status, "{$user->role->value} {$method} {$uri}");
            }
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_every_endpoint_refuses_a_suspended_customer(): void
    {
        $customer = $this->customer();
        $address = $this->addressOf($customer, default: true);
        $token = $this->tokenFor($customer);
        $customer->forceFill(['status' => 'suspended'])->save();

        foreach ($this->customerEndpoints() as ['method' => $method, 'uri' => $uri]) {
            $this->forgetAuthenticatedUser();
            $this->assertSame(403, $this->withToken($token)->json($method, $this->url($uri, $address->id))->status(), "{$method} {$uri}");
        }
    }

    public function test_every_address_endpoint_hides_other_customers_addresses(): void
    {
        $alice = $this->customer();
        $this->addressOf($alice, default: true);
        $bobsAddress = $this->addressOf($this->customer(), default: true);
        $before = $this->snapshot();
        $checked = 0;

        foreach ($this->customerEndpoints() as ['method' => $method, 'uri' => $uri]) {
            if (str_contains($uri, '{address}')) {
                $status = $this->signedInAs($alice)->json($method, $this->url($uri, $bobsAddress->id), ['title' => 'Hijack'])->status();
                $this->assertSame(404, $status, "{$method} {$uri}");
                $checked++;
            }
        }

        $this->assertSame(4, $checked);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_another_customers_order_is_not_found(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        $factory = Factory::factory()->create();
        $bobsOrder = $this->newOrder($factory, FactoryCustomerFactory::new()->for($factory)->forUser($bob)->create());
        $walkInOrder = $this->newOrder($factory);

        foreach ([$bobsOrder, $walkInOrder] as $order) {
            $this->assertApiError($this->signedInAs($alice)->getJson("/api/v1/customer/orders/{$order->id}/calculation"), 404);
        }
        $this->assertApiSuccess($this->signedInAs($bob)->getJson("/api/v1/customer/orders/{$bobsOrder->id}/calculation"));
        $this->assertApiError($this->signedInAs($bob)->getJson('/api/v1/customer/orders/abc/calculation'), 404);
    }
}
