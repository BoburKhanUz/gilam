<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\Orders\AddOrderItem;
use App\Enums\Permission;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\Service;
use App\Models\ServicePrice;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class ServiceCatalogTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    public function test_owner_creates_a_service_with_an_initial_price(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/services', [
            'name' => 'Carpet washing', 'kind' => 'main', 'pricing_unit' => 'sqm', 'price' => 12000,
        ]), 201);

        $this->assertSame('Carpet washing', $data['service']['name']);
        $this->assertSame('sqm', $data['service']['pricing_unit']);
        $this->assertTrue($data['service']['is_active']);
        $this->assertSame(1, $data['service']['sort_order']);
        $this->assertSame(12000, $data['service']['current_price']['amount']);

        $service = Service::withoutGlobalScopes()->findOrFail($data['service']['id']);
        $this->assertSame($factory->id, $service->factory_id);
        $this->assertSame($factory->owner_id, $service->created_by);
        $this->assertSame(
            [AuditAction::SERVICE_CREATED->value, AuditAction::SERVICE_PRICE_CHANGED->value],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );

        // The next service goes to the end of the list; no price = not orderable yet.
        $second = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/services', [
            'name' => 'Disinfection', 'kind' => 'additional', 'pricing_unit' => 'fixed',
        ]), 201);
        $this->assertSame(2, $second['service']['sort_order']);
        $this->assertNull($second['service']['current_price']);
    }

    public function test_service_validation(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/services', [
            'name' => '', 'kind' => 'magic', 'pricing_unit' => 'kg', 'price' => 12.5,
        ]), 422)->assertJsonValidationErrors(['name', 'kind', 'pricing_unit', 'price'], 'errors');

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/services', [
            'name' => 'Wash', 'kind' => 'main', 'pricing_unit' => 'sqm', 'price' => -1,
        ]), 422)->assertJsonValidationErrors(['price'], 'errors');

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/services', [
            'name' => 'Wash', 'kind' => 'main', 'pricing_unit' => 'sqm', 'factory_id' => 5, 'sort_order' => 1,
        ]), 422)->assertJsonValidationErrors(['factory_id', 'sort_order'], 'errors');

        $this->assertSame(0, Service::withoutGlobalScopes()->count());
    }

    public function test_an_initial_price_also_requires_pricing_manage(): void
    {
        $factory = Factory::factory()->create();
        $service = ['name' => 'Wash', 'kind' => 'main', 'pricing_unit' => 'sqm', 'price' => 10000];

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SERVICES_MANAGE])->postJson('/api/v1/organization/services', $service), 403);
        $this->assertSame(0, Service::withoutGlobalScopes()->count());

        unset($service['price']);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SERVICES_MANAGE])->postJson('/api/v1/organization/services', $service), 201);

        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SERVICES_MANAGE, Permission::PRICING_MANAGE])
            ->postJson('/api/v1/organization/services', [...$service, 'name' => 'Wash 2', 'price' => 10000]), 201);
    }

    public function test_update_changes_name_and_description_only(): void
    {
        $factory = Factory::factory()->create();
        $service = ServiceFactory::new()->for($factory)->create(['name' => 'Old']);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson("/api/v1/organization/services/{$service->id}", [
            'name' => 'New', 'description' => 'Deep clean',
        ]));
        $this->assertSame('New', $data['service']['name']);
        $this->assertSame('Deep clean', $data['service']['description']);

        $this->assertApiError($this->asOwnerOf($factory)->patchJson("/api/v1/organization/services/{$service->id}", [
            'kind' => 'delivery', 'pricing_unit' => 'piece', 'price' => 1, 'is_active' => false,
        ]), 422)->assertJsonValidationErrors(['kind', 'pricing_unit', 'price', 'is_active'], 'errors');

        $this->assertSame(PricingUnit::SQM, $service->fresh()->pricing_unit);
    }

    public function test_activate_deactivate_and_list_filter(): void
    {
        $factory = Factory::factory()->create();
        $service = ServiceFactory::new()->for($factory)->create();
        ServiceFactory::new()->for(Factory::factory()->create())->create(); // another factory's

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/services/{$service->id}/deactivate"));
        $this->assertFalse($data['service']['is_active']);

        $this->assertCount(1, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/services'))['items']);
        $this->assertCount(0, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/services?status=active'))['items']);
        $this->assertCount(1, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/services?status=inactive'))['items']);

        $this->assertTrue($this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/services/{$service->id}/activate"))['service']['is_active']);
        $this->assertSame(
            [AuditAction::SERVICE_DEACTIVATED->value, AuditAction::SERVICE_ACTIVATED->value],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_reorder(): void
    {
        $factory = Factory::factory()->create();
        [$a, $b, $c] = ServiceFactory::new()->for($factory)->count(3)->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->putJson('/api/v1/organization/services/order', ['service_ids' => [$c->id, $a->id, $b->id]]));

        $this->assertSame([$c->id, $a->id, $b->id], array_column($data['services'], 'id'));
        $this->assertSame([$c->id, $a->id, $b->id], array_column($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/services'))['items'], 'id'));
    }

    public function test_reorder_rejects_another_factorys_service(): void
    {
        $factory = Factory::factory()->create();
        $own = ServiceFactory::new()->for($factory)->create();
        $foreign = ServiceFactory::new()->for(Factory::factory()->create())->create(['sort_order' => 7]);

        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/services/order', ['service_ids' => [$foreign->id, $own->id]]), 422);
        $this->assertApiError($this->asOwnerOf($factory)->putJson('/api/v1/organization/services/order', ['service_ids' => [$own->id, $own->id]]), 422);

        $this->assertSame(7, Service::withoutGlobalScopes()->find($foreign->id)->sort_order);
    }

    public function test_price_change_keeps_history_and_order_snapshots(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        $item = (new AddOrderItem)->handle($order, $wash, length: '3', width: '4'); // priced at 12,000

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson("/api/v1/organization/services/{$wash->id}/prices", ['amount' => 14000]), 201);
        $this->assertSame(14000, $data['service']['current_price']['amount']);

        $prices = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/services/{$wash->id}/prices"))['prices'];
        $this->assertSame([14000, 12000], array_column($prices, 'amount'));
        $this->assertTrue($prices[0]['is_current']);
        $this->assertFalse($prices[1]['is_current']);
        $this->assertNotNull($prices[1]['effective_to']);

        // The existing order line keeps its snapshot.
        $this->assertSame(12000, $item->fresh()->unit_price);
        $this->assertSame(144000, $item->fresh()->estimated_amount);

        $log = AuditLog::where('action', AuditAction::SERVICE_PRICE_CHANGED->value)->sole();
        $this->assertEquals(['from' => 12000, 'to' => 14000], $log->metadata); // jsonb: key order not kept
    }

    public function test_price_validation(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();

        foreach ([-1, 12000.5, '12k', null] as $amount) {
            $this->assertApiError($this->asOwnerOf($factory)->postJson("/api/v1/organization/services/{$wash->id}/prices", ['amount' => $amount]), 422);
        }

        $this->assertSame(1, ServicePrice::where('service_id', $wash->id)->count());
    }

    public function test_permissions_for_services_and_prices(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();

        $this->assertApiError($this->asEmployeeOf($factory)->getJson('/api/v1/organization/services'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SERVICES_VIEW])->getJson('/api/v1/organization/services'));
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SERVICES_VIEW])->patchJson("/api/v1/organization/services/{$wash->id}", ['name' => 'X']), 403);
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SERVICES_VIEW])->getJson("/api/v1/organization/services/{$wash->id}/prices"), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::PRICING_VIEW])->getJson("/api/v1/organization/services/{$wash->id}/prices"));
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::PRICING_VIEW, Permission::SERVICES_MANAGE])->postJson("/api/v1/organization/services/{$wash->id}/prices", ['amount' => 1]), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::PRICING_MANAGE])->postJson("/api/v1/organization/services/{$wash->id}/prices", ['amount' => 13000]), 201);
    }

    /** FINAL_SYSTEM_CHECK.md C1: adding a service to an order (orders.update) needs the list to choose from. */
    public function test_an_employee_who_may_update_orders_lists_the_active_services(): void
    {
        ['factory' => $factory, 'wash' => $wash, 'blanket' => $blanket] = $this->factoryWithCatalog();
        $blanket->forceFill(['is_active' => false])->save();
        $updater = fn () => $this->asEmployeeOf($factory, [Permission::ORDERS_VIEW, Permission::ORDERS_UPDATE]);

        $names = fn (string $query) => array_column($this->assertApiSuccess($updater()->getJson('/api/v1/organization/services'.$query))['items'], 'name');
        $this->assertSame(['Carpet washing', 'Disinfection', 'Delivery'], $names(''));
        $this->assertSame([], $names('?status=inactive'), 'never the inactive ones');
        $this->assertSame(['Carpet washing', 'Blanket washing', 'Disinfection', 'Delivery'],
            array_column($this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SERVICES_VIEW])->getJson('/api/v1/organization/services'))['items'], 'name'));

        // Nothing else of the catalogue, and nothing without either permission.
        $this->assertApiError($updater()->getJson("/api/v1/organization/services/{$wash->id}"), 403);
        $this->assertApiError($updater()->getJson("/api/v1/organization/services/{$wash->id}/prices"), 403);
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::ORDERS_VIEW])->getJson('/api/v1/organization/services'), 403);
    }

    public function test_another_factorys_service_is_not_found(): void
    {
        $factory = Factory::factory()->create();
        $foreign = ServiceFactory::new()->for(Factory::factory()->create())->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(10000)->create(['name' => 'Foreign']);
        $owner = $this->asOwnerOf($factory);

        $this->assertApiError($owner->getJson("/api/v1/organization/services/{$foreign->id}"), 404);
        $this->assertApiError($owner->patchJson("/api/v1/organization/services/{$foreign->id}", ['name' => 'Hijacked']), 404);
        $this->assertApiError($owner->postJson("/api/v1/organization/services/{$foreign->id}/deactivate"), 404);
        $this->assertApiError($owner->getJson("/api/v1/organization/services/{$foreign->id}/prices"), 404);
        $this->assertApiError($owner->postJson("/api/v1/organization/services/{$foreign->id}/prices", ['amount' => 1]), 404);

        $fresh = Service::withoutGlobalScopes()->find($foreign->id);
        $this->assertSame('Foreign', $fresh->name);
        $this->assertTrue($fresh->is_active);
        $this->assertSame(1, ServicePrice::withoutGlobalScopes()->where('service_id', $foreign->id)->count());
    }
}
