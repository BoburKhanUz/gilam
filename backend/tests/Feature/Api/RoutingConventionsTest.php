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

    /** Deliberately public endpoints: customer registration, login (both steps with two-factor, Phase 16b) and the factory directory. */
    public const PUBLIC_ROUTES = ['api/v1/auth/register', 'api/v1/auth/login', 'api/v1/auth/two-factor/challenge',
        'api/v1/auth/sms/start', 'api/v1/auth/sms/verify',
        'api/v1/auth/telegram/start', 'api/v1/auth/telegram/verify', 'api/v1/auth/telegram/webhook', 'api/v1/factories', 'api/v1/regions', 'api/v1/factories/nearby',
        'api/v1/factories/{factory}', 'api/v1/factories/{factory}/estimate'];

    /** Public POSTs that compute without storing anything (tested in PublicEstimateTest). */
    public const PUBLIC_CALCULATIONS = ['api/v1/factories/{factory}/estimate'];

    public function test_every_organization_route_except_context_names_its_permission(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/organization/') || $route->uri() === 'api/v1/organization/context') {
                continue;
            }

            $abilities = array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'can:'));
            $this->assertNotEmpty($abilities, "Organization route without a permission: {$route->uri()}");
        }
    }

    public function test_every_admin_route_is_super_admin_only(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/admin/')) {
                $this->assertContains('role:super_admin', $route->gatherMiddleware(), "Admin route without role check: {$route->uri()}");
            }
        }
    }

    public function test_public_routes_are_read_only_except_register_login_and_estimates(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), self::PUBLIC_CALCULATIONS, true)) {
                $this->assertSame(['POST'], $route->methods(), $route->uri());
                $this->assertContains('throttle:estimates', $route->gatherMiddleware(), $route->uri());
            } elseif (in_array($route->uri(), self::PUBLIC_ROUTES, true) && in_array(explode('/', $route->uri())[2], ['factories', 'regions'], true)) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri());
            }
        }
    }

    public function test_every_non_public_route_requires_authentication(): void
    {
        $public = self::PUBLIC_ROUTES;

        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), $public, true)) {
                continue;
            }

            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), "Route without auth: {$route->uri()}");
            $this->assertContains('active', $route->gatherMiddleware(), "Route without active check: {$route->uri()}");
        }
    }
}
