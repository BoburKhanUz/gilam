<?php

namespace Tests\Feature\Security;

use App\Http\Routing\RouteIds;
use App\Models\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/**
 * Phase 14, D1 (F1): a resource id that is not a positive number fitting a
 * PostgreSQL bigint never reaches the database — the route does not match,
 * so the answer is the ordinary 404 instead of a 500 with SQL details.
 */
class RouteIdTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    /** Not a positive bigint: letters, exponent, sign, zero, leading zero, decimal, too long (> bigint), whitespace, SQL. */
    private const MALFORMED = ['abc', '1e3', '-1', '0', '01', '1.5', '99999999999999999999', '9223372036854775808', '1%20', "1'%20OR%20'1'='1"];

    /** Parameters that are not bigint ids: notifications are addressed by UUID. */
    private const OTHER_PARAMETERS = ['notification' => '[\\da-fA-F]{8}-[\\da-fA-F]{4}-[\\da-fA-F]{4}-[\\da-fA-F]{4}-[\\da-fA-F]{12}'];

    /** @return list<Route> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => in_array('api', $route->gatherMiddleware(), true)));
    }

    public function test_every_route_parameter_is_constrained(): void
    {
        foreach ($this->apiRoutes() as $route) {
            foreach ($route->parameterNames() as $name) {
                $expected = self::OTHER_PARAMETERS[$name] ?? RouteIds::PATTERN;
                $this->assertContains($name, [...RouteIds::PARAMETERS, ...array_keys(self::OTHER_PARAMETERS)],
                    "{$route->uri()}: parameter {{$name}} has no id pattern (add it to RouteIds::PARAMETERS)");
                $this->assertSame($expected, $route->wheres[$name] ?? null, "{$route->uri()}: {{$name}}");
            }
        }
    }

    public function test_the_pattern_accepts_exactly_positive_ids_within_bigint(): void
    {
        $matches = fn (string $id) => preg_match('/^'.RouteIds::PATTERN.'$/', $id) === 1;

        foreach (['1', '9', '10', '123456', '999999999999999999'] as $id) {
            $this->assertTrue($matches($id), $id);
        }
        foreach (['', '0', '01', '-1', '+1', '1.0', '1e3', 'abc', ' 1', '1 ', '1000000000000000000', '9223372036854775807'] as $id) {
            $this->assertFalse($matches($id), $id);
        }
        $this->assertLessThan(PHP_INT_MAX, (int) '999999999999999999', 'the longest accepted id fits a bigint');
    }

    public function test_malformed_ids_are_404_on_every_route_without_a_query(): void
    {
        $factory = Factory::factory()->create();
        $routes = array_filter($this->apiRoutes(), fn (Route $route) => array_intersect($route->parameterNames(), RouteIds::PARAMETERS) !== []);
        $this->assertGreaterThan(60, count($routes), 'the id routes of every surface are covered');

        // Control: a well-formed id does reach the database (the counter works).
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->asOwnerOf($factory)->getJson('/api/v1/organization/orders/1')->assertNotFound();
        $this->assertGreaterThan(0, $queries);
        $this->app['events']->forget('Illuminate\Database\Events\QueryExecuted');

        foreach (['owner' => fn () => $this->asOwnerOf($factory), 'super admin' => fn () => $this->asSuperAdmin(), 'anonymous' => fn () => $this->anonymous()] as $actor => $signIn) {
            $signIn();
            foreach ($routes as $route) {
                $method = $route->methods()[0];
                foreach (self::MALFORMED as $bad) {
                    $uri = '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => in_array($m[1], RouteIds::PARAMETERS, true) ? $bad : '1', $route->uri());

                    $queries = 0;
                    DB::listen(function () use (&$queries) {
                        $queries++;
                    });
                    $response = $this->json($method, $uri);

                    $this->assertSame(404, $response->status(), "{$actor} {$method} {$uri}");
                    $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
                    $this->assertSame(0, $queries, "{$actor} {$method} {$uri} ran a query");
                    DB::flushQueryLog();
                    $this->app['events']->forget('Illuminate\Database\Events\QueryExecuted');
                }
            }
        }
    }

    public function test_well_formed_unknown_ids_are_still_404(): void
    {
        $factory = Factory::factory()->create();

        foreach (['/api/v1/organization/orders/', '/api/v1/organization/customers/', '/api/v1/organization/services/',
            '/api/v1/organization/employees/', '/api/v1/organization/expenses/'] as $prefix) {
            $this->assertApiError($this->asOwnerOf($factory)->getJson($prefix.'999999999999999999'), 404);
        }
        $this->assertApiError($this->anonymous()->getJson('/api/v1/factories/999999999999999999'), 404);
        $this->assertApiError($this->asSuperAdmin()->getJson('/api/v1/admin/subscription-plans/999999999999999999'), 404);
    }
}
