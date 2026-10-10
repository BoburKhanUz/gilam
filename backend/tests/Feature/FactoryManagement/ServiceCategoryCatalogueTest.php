<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\Services\ServiceCatalogue;
use App\Enums\Permission;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Factories\ServiceFactory;
use Database\Seeders\ServiceCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

/** The customer app's service catalogue ("Xizmatlar"): docs/api/v1/service-catalogue.md. */
class ServiceCategoryCatalogueTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    private ServiceCategory $carpet;

    private ServiceCategory $blanket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carpet = ServiceCategory::factory()->create(['code' => 'carpet', 'name_uz' => 'Gilam yuvish', 'name_ru' => 'Стирка ковров', 'icon_key' => 'carpet', 'sort_order' => 1]);
        $this->blanket = ServiceCategory::factory()->create(['code' => 'blanket', 'name_uz' => 'Adyol yuvish', 'name_ru' => 'Стирка одеял', 'icon_key' => 'blanket', 'sort_order' => 2]);
    }

    private function factoryAt(string $name, float $lat = 41.32, float $lng = 69.28, array $attributes = []): Factory
    {
        return Factory::factory()->create(['display_name' => $name, 'latitude' => $lat, 'longitude' => $lng, ...$attributes]);
    }

    private function offer(Factory $factory, ?ServiceCategory $category, ?int $price, array $attributes = [], PricingUnit $unit = PricingUnit::SQM): Service
    {
        $builder = ServiceFactory::new()->for($factory)->kind(ServiceKind::MAIN, $unit);
        if ($price !== null) {
            $builder = $builder->priced($price);
        }

        return $builder->create(['category_id' => $category?->id, ...$attributes]);
    }

    /** @return list<array<string, mixed>> */
    private function catalogue(?string $language = null): array
    {
        $this->app->make(ServiceCatalogue::class)->forget();
        $response = $this->anonymous()->getJson('/api/v1/service-categories', $language === null ? [] : ['Accept-Language' => $language]);

        return $this->assertApiSuccess($response)['categories'];
    }

    public function test_the_catalogue_lists_active_categories_in_order_with_localized_names(): void
    {
        ServiceCategory::factory()->inactive()->create(['code' => 'hidden', 'sort_order' => 0]);
        ServiceCategory::factory()->create(['code' => 'curtain', 'name_uz' => 'Parda yuvish', 'name_ru' => 'Стирка штор', 'sort_order' => 2]); // tie → id

        $response = $this->anonymous()->getJson('/api/v1/service-categories');
        $data = $this->assertApiSuccess($response);
        $this->assertSame('uz', $data['locale']);
        $this->assertSame('uz', $response->headers->get('Content-Language'));
        $this->assertStringContainsString('Accept-Language', (string) $response->headers->get('Vary'));
        $this->assertSame(['carpet', 'blanket', 'curtain'], array_column($data['categories'], 'code'));
        $this->assertSame(['id' => $this->carpet->id, 'code' => 'carpet', 'name' => 'Gilam yuvish', 'icon_key' => 'carpet', 'factories_count' => 0], $data['categories'][0]);

        $this->assertSame(['Стирка ковров', 'Стирка одеял', 'Стирка штор'], array_column($this->catalogue('ru-RU,ru;q=0.9,en;q=0.5'), 'name'));
        $this->assertSame('Gilam yuvish', $this->catalogue('en-US')[0]['name'], 'unsupported languages fall back to uz');
        $this->assertSame('Gilam yuvish', $this->catalogue('uz')[0]['name']);
    }

    public function test_factories_count_counts_only_visible_factories_with_an_active_priced_mapped_service(): void
    {
        $twice = $this->factoryAt('Two carpet services');
        $this->offer($twice, $this->carpet, 12_000);
        $this->offer($twice, $this->carpet, 18_000);
        $this->offer($twice, $this->blanket, 35_000);
        $this->offer($this->factoryAt('Carpet only'), $this->carpet, 11_000);

        // None of these offer anything.
        $this->offer($this->factoryAt('Unpriced'), $this->carpet, null);
        $this->offer($this->factoryAt('Inactive service'), $this->carpet, 10_000, ['is_active' => false]);
        $this->offer($this->factoryAt('Deleted service'), $this->carpet, 10_000)->delete();
        $this->offer($this->factoryAt('Unmapped'), null, 10_000);
        $this->offer($this->factoryAt('Suspended', attributes: ['status' => 'suspended']), $this->carpet, 10_000);
        $this->offer(Factory::factory()->create(['latitude' => null, 'longitude' => null]), $this->carpet, 10_000);
        $deleted = $this->factoryAt('Deleted factory');
        $this->offer($deleted, $this->carpet, 10_000);
        $deleted->delete();
        $closed = $this->factoryAt('Price closed');
        $service = $this->offer($closed, $this->blanket, 10_000);
        $service->currentPrice->forceFill(['effective_to' => now()])->save();

        $counts = array_column($this->catalogue(), 'factories_count', 'code');
        $this->assertSame(['carpet' => 2, 'blanket' => 1], $counts);

        // The filter applies the very same rule.
        $listed = $this->getJson("/api/v1/factories?category_id={$this->carpet->id}");
        $this->assertSame(['Carpet only', 'Two carpet services'], array_column($this->assertApiSuccess($listed)['items'], 'display_name'));
        $this->assertSame(2, $listed->json('meta.pagination.total'));
    }

    public function test_the_catalogue_is_cached_and_cleared_by_catalogue_and_mapping_changes(): void
    {
        $factory = $this->factoryAt('Toza');
        $service = $this->offer($factory, null, 12_000);
        $this->assertSame(0, $this->catalogue()[0]['factories_count']);

        // A change that does not go through the domain actions shows only after the TTL.
        Service::query()->whereKey($service->id)->update(['category_id' => $this->carpet->id]);
        $this->assertSame(0, $this->anonymous()->getJson('/api/v1/service-categories')->json('data.categories.0.factories_count'));
        $this->travel(ServiceCatalogue::CACHE_TTL_SECONDS + 1)->seconds();
        $this->assertSame(1, $this->anonymous()->getJson('/api/v1/service-categories')->json('data.categories.0.factories_count'));

        // Mapping through the organization API clears it at once.
        $this->asOwnerOf($factory)->patchJson("/api/v1/organization/services/{$service->id}", ['category_id' => null])->assertOk();
        $this->assertSame(0, $this->anonymous()->getJson('/api/v1/service-categories')->json('data.categories.0.factories_count'));

        // So does deactivating a mapped service, or a Super Admin edit.
        $this->asOwnerOf($factory)->patchJson("/api/v1/organization/services/{$service->id}", ['category_id' => $this->carpet->id])->assertOk();
        $this->assertSame(1, $this->anonymous()->getJson('/api/v1/service-categories')->json('data.categories.0.factories_count'));
        $this->asOwnerOf($factory)->postJson("/api/v1/organization/services/{$service->id}/deactivate")->assertOk();
        $this->assertSame(0, $this->anonymous()->getJson('/api/v1/service-categories')->json('data.categories.0.factories_count'));
        $this->asSuperAdmin()->patchJson("/api/v1/admin/service-categories/{$this->carpet->id}", ['name_uz' => 'Gilamlar'])->assertOk();
        $this->assertSame('Gilamlar', $this->anonymous()->getJson('/api/v1/service-categories')->json('data.categories.0.name'));
    }

    public function test_the_directory_filters_by_category_with_the_cheapest_offer(): void
    {
        $a = $this->factoryAt('Alpha');
        $this->offer($a, $this->carpet, 18_000, ['sort_order' => 1]);
        $this->offer($a, $this->carpet, 12_000, ['sort_order' => 2]);
        $this->offer($a, $this->carpet, 9_000, ['is_active' => false]); // not offered
        $this->offer($a, $this->blanket, 5_000);
        $b = $this->factoryAt('Beta');
        $this->offer($b, $this->carpet, 30_000, unit: PricingUnit::PIECE);
        $this->offer($this->factoryAt('Gamma'), $this->blanket, 35_000);

        $items = $this->assertApiSuccess($this->anonymous()->getJson("/api/v1/factories?category_id={$this->carpet->id}"))['items'];
        $this->assertSame(['Alpha', 'Beta'], array_column($items, 'display_name'));
        $this->assertSame(['category_id' => $this->carpet->id, 'from_price' => 12_000, 'pricing_unit' => 'sqm'], $items[0]['category_offer']);
        $this->assertSame(['category_id' => $this->carpet->id, 'from_price' => 30_000, 'pricing_unit' => 'piece'], $items[1]['category_offer']);
        $this->assertArrayNotHasKey('services', $items[0]);

        // The other filters still apply.
        $this->assertSame(['Beta'], array_column($this->getJson("/api/v1/factories?category_id={$this->carpet->id}&search=bet")->json('data.items'), 'display_name'));
        $this->assertSame(2, $this->getJson("/api/v1/factories?category_id={$this->carpet->id}&per_page=1")->json('meta.pagination.last_page'));

        // Without the filter the response is exactly as before.
        $plain = $this->getJson('/api/v1/factories')->json('data.items');
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_column($plain, 'display_name'));
        foreach ($plain as $item) {
            $this->assertArrayNotHasKey('category_offer', $item);
        }
    }

    public function test_nearby_filters_by_category(): void
    {
        $near = $this->factoryAt('Near', 41.320, 69.280);
        $this->offer($near, $this->carpet, 15_000);
        $this->offer($this->factoryAt('Near blanket', 41.321, 69.281), $this->blanket, 35_000);
        $this->offer($this->factoryAt('Far', 41.550, 69.600), $this->carpet, 10_000);

        $data = $this->assertApiSuccess($this->anonymous()->getJson("/api/v1/factories/nearby?latitude=41.311081&longitude=69.279737&category_id={$this->carpet->id}"));
        $this->assertSame(['Near'], array_column($data['factories'], 'display_name'));
        $this->assertSame(['category_id' => $this->carpet->id, 'from_price' => 15_000, 'pricing_unit' => 'sqm'], $data['factories'][0]['category_offer']);
        $this->assertGreaterThan(0, $data['factories'][0]['distance_km']);
        $this->assertSame($this->carpet->id, $data['search']['category_id']);

        $wide = $this->getJson("/api/v1/factories/nearby?latitude=41.311081&longitude=69.279737&radius_km=50&category_id={$this->carpet->id}")->json('data.factories');
        $this->assertSame(['Near', 'Far'], array_column($wide, 'display_name'));

        $plain = $this->assertApiSuccess($this->getJson('/api/v1/factories/nearby?latitude=41.311081&longitude=69.279737'));
        $this->assertSame(['Near', 'Near blanket'], array_column($plain['factories'], 'display_name'));
        $this->assertArrayNotHasKey('category_offer', $plain['factories'][0]);
        $this->assertSame(['latitude', 'longitude', 'radius_km'], array_keys($plain['search']));
    }

    public function test_the_category_filter_is_validated(): void
    {
        $inactive = ServiceCategory::factory()->inactive()->create();

        foreach (['abc', '0', '1.5', '999999', (string) $inactive->id, '99999999999999999999'] as $value) {
            $this->assertApiError($this->anonymous()->getJson("/api/v1/factories?category_id={$value}"), 422)
                ->assertJsonValidationErrors(['category_id'], 'errors');
            $this->assertApiError($this->getJson("/api/v1/factories/nearby?latitude=41.3&longitude=69.2&category_id={$value}"), 422)
                ->assertJsonValidationErrors(['category_id'], 'errors');
        }
    }

    public function test_the_public_profile_names_each_services_category(): void
    {
        $factory = $this->factoryAt('Toza');
        $listed = $this->offer($factory, $this->carpet, 12_000);
        $unlisted = $this->offer($factory, null, 5_000);

        $services = collect($this->assertApiSuccess($this->anonymous()->getJson("/api/v1/factories/{$factory->id}"))['factory']['services'])->keyBy('id');
        $this->assertSame($this->carpet->id, $services[$listed->id]['category_id']);
        $this->assertNull($services[$unlisted->id]['category_id']);
    }

    public function test_a_factory_maps_its_services_to_active_categories(): void
    {
        $factory = $this->factoryAt('Toza');
        $inactive = ServiceCategory::factory()->inactive()->create();

        $created = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/services', [
            'name' => 'Carpet washing', 'kind' => 'main', 'pricing_unit' => 'sqm', 'category_id' => $this->carpet->id, 'price' => 12_000,
        ]), 201)['service'];
        $this->assertSame($this->carpet->id, $created['category_id']);
        $this->assertSame(['id' => $this->carpet->id, 'code' => 'carpet', 'name_uz' => 'Gilam yuvish', 'name_ru' => 'Стирка ковров',
            'icon_key' => 'carpet', 'is_active' => true], $created['category']);
        $this->assertSame($this->carpet->id, AuditLog::query()->where('action', AuditAction::SERVICE_CREATED->value)->sole()->metadata['category_id']);

        $this->assertApiError($this->postJson('/api/v1/organization/services', ['name' => 'Old', 'kind' => 'main', 'pricing_unit' => 'sqm',
            'category_id' => $inactive->id]), 422)->assertJsonValidationErrors(['category_id'], 'errors');
        $this->assertApiError($this->postJson('/api/v1/organization/services', ['name' => 'Nope', 'kind' => 'main', 'pricing_unit' => 'sqm',
            'category_id' => 999999]), 422)->assertJsonValidationErrors(['category_id'], 'errors');
        $plain = $this->assertApiSuccess($this->postJson('/api/v1/organization/services', ['name' => 'Unlisted', 'kind' => 'main', 'pricing_unit' => 'sqm']), 201)['service'];
        $this->assertNull($plain['category_id']);
        $this->assertNull($plain['category']);

        $id = $created['id'];
        $moved = $this->assertApiSuccess($this->patchJson("/api/v1/organization/services/{$id}", ['category_id' => $this->blanket->id]))['service'];
        $this->assertSame($this->blanket->id, $moved['category']['id']);
        $update = AuditLog::query()->where('action', AuditAction::SERVICE_UPDATED->value)->latest('id')->firstOrFail();
        $this->assertSame([$this->carpet->id, $this->blanket->id], $update->metadata['changes']['category_id']);

        // The current category stays acceptable after a deactivation; another inactive one does not.
        $this->blanket->forceFill(['is_active' => false])->save();
        $kept = $this->assertApiSuccess($this->patchJson("/api/v1/organization/services/{$id}", ['name' => 'Carpets', 'category_id' => $this->blanket->id]))['service'];
        $this->assertFalse($kept['category']['is_active']);
        $this->assertApiError($this->patchJson("/api/v1/organization/services/{$id}", ['category_id' => $inactive->id]), 422)
            ->assertJsonValidationErrors(['category_id'], 'errors');
        $this->assertApiError($this->patchJson("/api/v1/organization/services/{$plain['id']}", ['category_id' => $this->blanket->id]), 422)
            ->assertJsonValidationErrors(['category_id'], 'errors');

        $unlisted = $this->assertApiSuccess($this->patchJson("/api/v1/organization/services/{$id}", ['category_id' => null]))['service'];
        $this->assertNull($unlisted['category']);

        $listing = $this->assertApiSuccess($this->getJson('/api/v1/organization/services'))['items'];
        $this->assertSame([null, null], array_column($listing, 'category_id'));
    }

    public function test_mapping_needs_services_manage(): void
    {
        $factory = $this->factoryAt('Toza');
        $this->seedPermissions();
        $service = $this->offer($factory, null, 12_000);

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SERVICES_VIEW])
            ->patchJson("/api/v1/organization/services/{$service->id}", ['category_id' => $this->carpet->id]), 403);
        $this->assertNull($service->refresh()->category_id);

        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SERVICES_MANAGE])
            ->patchJson("/api/v1/organization/services/{$service->id}", ['category_id' => $this->carpet->id]));
        $this->assertSame($this->carpet->id, $service->refresh()->category_id);
    }

    public function test_the_super_admin_manages_the_catalogue(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->offer($this->factoryAt('Toza'), $this->carpet, 12_000);
        $this->offer($this->factoryAt('Pok'), $this->carpet, null);

        $list = $this->assertApiSuccess($this->signedInAs($admin)->getJson('/api/v1/admin/service-categories'))['categories'];
        $this->assertSame(['carpet', 'blanket'], array_column($list, 'code'));
        $this->assertSame([2, 0], array_column($list, 'services_count'));

        $created = $this->assertApiSuccess($this->postJson('/api/v1/admin/service-categories', [
            'code' => 'sofa', 'name_uz' => 'Divan tozalash', 'name_ru' => 'Чистка диванов', 'icon_key' => 'sofa', 'sort_order' => 5,
        ]), 201)['category'];
        $this->assertSame(['sofa', true, 0, 5], [$created['code'], $created['is_active'], $created['services_count'], $created['sort_order']]);
        $url = "/api/v1/admin/service-categories/{$created['id']}";

        $this->assertSame('Divan', $this->assertApiSuccess($this->patchJson($url, ['name_uz' => 'Divan']))['category']['name_uz']);
        $this->assertApiSuccess($this->patchJson($url, ['name_uz' => 'Divan'])); // unchanged: not audited again
        $this->assertFalse($this->assertApiSuccess($this->postJson("{$url}/deactivate"))['category']['is_active']);
        $this->assertApiSuccess($this->postJson("{$url}/deactivate")); // idempotent
        $this->assertNotContains('sofa', array_column($this->catalogue(), 'code'));
        $this->assertTrue($this->assertApiSuccess($this->signedInAs($admin)->postJson("{$url}/activate"))['category']['is_active']);
        $this->assertContains('sofa', array_column($this->catalogue(), 'code'));
        $this->assertSame('sofa', $this->assertApiSuccess($this->signedInAs($admin)->getJson($url))['category']['code']);

        $this->assertSame(
            ['service_category.created', 'service_category.updated', 'service_category.deactivated', 'service_category.activated'],
            AuditLog::query()->where('action', 'like', 'service_category.%')->orderBy('id')->pluck('action')->all(),
        );
        $this->assertNull(AuditLog::query()->where('action', 'service_category.created')->sole()->factory_id);
        // A platform action: the Super Admin's audit log shows it in full.
        $platform = $this->signedInAs($admin)->getJson('/api/v1/admin/audit-logs?scope=platform&action=service_category.created')->json('data.items');
        $this->assertSame(['code' => 'sofa'], $platform[0]['metadata']);

        $this->assertApiError($this->getJson('/api/v1/admin/service-categories/999999'), 404);
    }

    public function test_catalogue_validation(): void
    {
        $this->asSuperAdmin();

        $this->assertApiError($this->postJson('/api/v1/admin/service-categories', [
            'code' => 'Carpet Washing', 'name_uz' => 'x', 'icon_key' => 'Bad Icon', 'sort_order' => -1, 'is_active' => false,
        ]), 422)->assertJsonValidationErrors(['code', 'name_uz', 'name_ru', 'icon_key', 'sort_order', 'is_active'], 'errors');
        $this->assertApiError($this->postJson('/api/v1/admin/service-categories', ['code' => 'carpet', 'name_uz' => 'Gilam', 'name_ru' => 'Ковры']), 422)
            ->assertJsonValidationErrors(['code'], 'errors');
        $this->assertApiError($this->patchJson("/api/v1/admin/service-categories/{$this->carpet->id}", ['code' => 'rugs', 'is_active' => false]), 422)
            ->assertJsonValidationErrors(['code', 'is_active'], 'errors');
        $this->assertSame('carpet', $this->carpet->refresh()->code);
    }

    public function test_only_the_super_admin_manages_the_catalogue(): void
    {
        $factory = $this->factoryAt('Toza');
        foreach ([fn () => $this->asOwnerOf($factory), fn () => $this->signedInAs($this->customer())] as $as) {
            $this->assertApiError($as()->postJson('/api/v1/admin/service-categories', ['code' => 'sofa', 'name_uz' => 'Divan', 'name_ru' => 'Диван']), 403);
            $this->assertApiError($as()->postJson("/api/v1/admin/service-categories/{$this->carpet->id}/deactivate"), 403);
        }
        $this->assertApiError($this->anonymous()->getJson('/api/v1/admin/service-categories'), 401);
        $this->assertTrue($this->carpet->refresh()->is_active);
        $this->assertDatabaseCount('service_categories', 2);
    }

    public function test_the_starter_catalogue_seeder_is_idempotent_and_keeps_edits(): void
    {
        $this->seed(ServiceCategorySeeder::class);
        $this->carpet->refresh();
        $this->assertSame('Gilam yuvish', $this->carpet->name_uz, 'an existing code is left as it was');

        $this->carpet->forceFill(['name_uz' => 'Gilamlar'])->save();
        $this->seed(ServiceCategorySeeder::class);

        $this->assertSame('Gilamlar', $this->carpet->refresh()->name_uz);
        $this->assertSame(count(ServiceCategorySeeder::CATEGORIES), ServiceCategory::query()->count());
        $this->assertSame('Стирка штор', ServiceCategory::query()->where('code', 'curtain')->value('name_ru'));
    }
}
