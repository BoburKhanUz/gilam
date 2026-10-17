<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/**
 * Phase 16c: the public routes (factory directory, estimates) have no auth
 * middleware, yet a request with a valid token counts for its user there too;
 * only requests without one share their address's allowance — many customers
 * behind one carrier address (CGNAT) would otherwise share 60 a minute.
 */
class PublicRouteLimitTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    public function test_an_address_that_used_up_its_allowance_still_serves_signed_in_customers(): void
    {
        $catalog = $this->factoryWithCatalog();
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/factories')->assertOk();
        }
        $this->assertApiError($this->getJson('/api/v1/factories'), 429);

        $this->signedInAs(User::factory()->create());
        $this->getJson('/api/v1/factories')->assertOk();
        $this->getJson("/api/v1/factories/{$catalog['factory']->id}")->assertOk();
        $this->signedInAs(User::factory()->create());
        $this->getJson('/api/v1/factories/nearby?latitude=41.3&longitude=69.2')->assertOk();

        // A token that is not valid counts for the address.
        $this->forgetAuthenticatedUser();
        $this->withToken('1|not-a-real-token');
        $this->assertApiError($this->getJson('/api/v1/factories'), 429);
    }

    public function test_a_signed_in_customer_has_120_requests_a_minute_on_public_routes(): void
    {
        $this->signedInAs(User::factory()->create());
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/factories')->assertOk();
        }
        $this->assertApiError($this->getJson('/api/v1/factories'), 429);

        // Neither another customer nor the address itself is affected.
        $this->signedInAs(User::factory()->create());
        $this->getJson('/api/v1/factories')->assertOk();
        $this->forgetAuthenticatedUser();
        $this->withoutToken()->getJson('/api/v1/factories')->assertOk();
    }

    public function test_estimates_count_per_signed_in_customer(): void
    {
        $catalog = $this->factoryWithCatalog();
        $estimate = fn () => $this->postJson("/api/v1/factories/{$catalog['factory']->id}/estimate",
            ['items' => [['service_id' => $catalog['wash']->id, 'length' => '2', 'width' => '2']]]);

        $this->signedInAs(User::factory()->create());
        for ($i = 0; $i < 30; $i++) {
            $this->assertApiSuccess($estimate());
        }
        $this->assertApiError($estimate(), 429);

        $this->signedInAs(User::factory()->create());
        $this->assertApiSuccess($estimate());
        $this->forgetAuthenticatedUser();
        $this->withoutToken();
        $this->assertApiSuccess($estimate());
    }
}
