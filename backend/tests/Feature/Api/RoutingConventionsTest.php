<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

class RoutingConventionsTest extends TestCase
{
    /** @return list<Route> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => in_array('api', $route->gatherMiddleware(), true),
        ));
    }

    public function test_every_api_route_is_versioned(): void
    {
        $this->assertNotEmpty($this->apiRoutes());

        foreach ($this->apiRoutes() as $route) {
            $this->assertStringStartsWith('api/v1/', $route->uri(), "Unversioned API route: {$route->uri()}");
        }
    }

    public function test_the_only_self_registration_endpoint_is_customer_registration(): void
    {
        $registration = array_filter(
            $this->apiRoutes(),
            fn (Route $route) => str_contains($route->uri(), 'register') || str_contains($route->uri(), 'signup'),
        );

        $this->assertSame(['api/v1/auth/register'], array_values(array_map(fn (Route $r) => $r->uri(), $registration)));
    }

    public function test_every_organization_route_resolves_the_tenant_server_side(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/organization/')) {
                $this->assertContains('tenant', $route->gatherMiddleware(), "Organization route without tenant: {$route->uri()}");
            }
        }
    }

    public function test_every_non_public_route_requires_authentication(): void
    {
        $public = ['api/v1/auth/register', 'api/v1/auth/login'];

        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), $public, true)) {
                continue;
            }

            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), "Route without auth: {$route->uri()}");
            $this->assertContains('active', $route->gatherMiddleware(), "Route without active check: {$route->uri()}");
        }
    }
}
