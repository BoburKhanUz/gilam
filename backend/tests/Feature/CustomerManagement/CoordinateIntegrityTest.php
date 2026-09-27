<?php

namespace Tests\Feature\CustomerManagement;

use App\Models\Factory;
use App\Models\FactoryCustomer;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

/** Coordinates are both-or-neither at the API and in PostgreSQL (Phase 5 fixed a NULL-logic gap). */
class CoordinateIntegrityTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    public function test_database_rejects_half_a_factory_location(): void
    {
        $factory = Factory::factory()->create();

        foreach ([['latitude' => null], ['longitude' => null]] as $half) {
            try {
                DB::transaction(fn () => DB::table('factories')->where('id', $factory->id)->update($half)); // savepoint
                $this->fail('Half a location was stored.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('factories_coordinates_check', $e->getMessage());
            }
        }
    }

    public function test_database_rejects_half_a_customer_location(): void
    {
        $customer = FactoryCustomerFactory::new()->create();

        $this->expectException(QueryException::class);
        DB::table('factory_customers')->where('id', $customer->id)->update(['latitude' => 41.3]);
    }

    public function test_api_refuses_to_change_one_coordinate_alone(): void
    {
        $factory = Factory::factory()->create();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $customer->forceFill(['latitude' => 41.3, 'longitude' => 69.2])->save();
        $owner = $this->asOwnerOf($factory);

        foreach ([['latitude' => null], ['longitude' => null], ['latitude' => 41.0], ['latitude' => 41.0, 'longitude' => null]] as $partial) {
            $this->assertApiError($owner->patchJson('/api/v1/organization/profile', $partial), 422);
            $this->assertApiError($owner->patchJson("/api/v1/organization/customers/{$customer->id}", $partial), 422);
        }

        $this->assertNotNull($factory->fresh()->latitude);
        $this->assertNotNull($factory->fresh()->longitude);

        // Clearing both together is allowed.
        $this->assertApiSuccess($owner->patchJson("/api/v1/organization/customers/{$customer->id}", ['latitude' => null, 'longitude' => null]));
        $this->assertNull(FactoryCustomer::withoutGlobalScopes()->find($customer->id)->latitude);
    }
}
