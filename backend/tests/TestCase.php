<?php

namespace Tests;

use App\Enums\Permission;
use App\Models\User;
use App\Tenancy\FactoryMembership;
use App\Tenancy\FactoryMembershipResolver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeFactoryMembershipResolver;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuses to run any test (before RefreshDatabase migrates anything)
     * unless the configured database is a dedicated *_test database.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        self::assertSafeTestDatabase($connection, (string) $app['config']->get("database.connections.{$connection}.database"));

        return $app;
    }

    public static function assertSafeTestDatabase(string $connection, string $database): void
    {
        if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
            throw new \RuntimeException(
                "Refusing to run tests against database [{$database}] on connection [{$connection}]: "
                .'the test suite only runs on a PostgreSQL database whose name ends in "_test".'
            );
        }
    }

    /** Asserts the standard success envelope and returns `data`. */
    protected function assertApiSuccess(TestResponse $response, int $status = 200): array
    {
        $response->assertStatus($status)
            ->assertJsonStructure(['success', 'message', 'data'])
            ->assertJsonPath('success', true);

        $this->assertIsString($response->json('message'));
        $this->assertIsArray($response->json('data'));
        $this->assertArrayNotHasKey('errors', $response->json());

        return $response->json('data');
    }

    /** Asserts the standard error envelope: success=false, message, errors object. */
    protected function assertApiError(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status)
            ->assertJsonStructure(['success', 'message', 'errors'])
            ->assertJsonPath('success', false);

        $this->assertIsString($response->json('message'));
        $this->assertNotSame('', $response->json('message'));
        $this->assertArrayNotHasKey('data', $response->json());
        // Always a JSON object, never [] or null.
        $this->assertMatchesRegularExpression('/"errors":\{/', $response->getContent());

        return $response;
    }

    /** Issues a real Sanctum token (not actingAs) so the full auth stack is exercised. */
    protected function tokenFor(User $user, string $device = 'test-device'): string
    {
        return $user->issueAccessToken($device)->plainTextToken;
    }

    /**
     * Sanctum caches the resolved user, and scoped services (the tenant
     * context) live for the app instance; reset both between requests in one
     * test, as a real server does between requests.
     */
    protected function forgetAuthenticatedUser(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();
    }

    /**
     * Simulates a factory membership (the Factory domain arrives in Phase 3)
     * through the same resolver seam the real implementation will use.
     *
     * @param  list<Permission>  $permissions
     */
    protected function givenMembership(User $user, int $factoryId, bool $isOwner, array $permissions = []): void
    {
        $resolver = $this->app->make(FactoryMembershipResolver::class);

        if (! $resolver instanceof FakeFactoryMembershipResolver) {
            $resolver = new FakeFactoryMembershipResolver;
            $this->app->instance(FactoryMembershipResolver::class, $resolver);
        }

        $resolver->add(new FactoryMembership($user->getKey(), $factoryId, $isOwner, $permissions));
    }
}
