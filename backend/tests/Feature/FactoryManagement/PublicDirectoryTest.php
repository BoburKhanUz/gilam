<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Directory\FactoryDirectory;
use App\Domain\Pricing\ChangeServicePrice;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\Factory;
use App\Models\FactoryWorkingHour;
use Carbon\CarbonImmutable;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\TestCase;

class PublicDirectoryTest extends TestCase
{
    use ActsInOrganization, RefreshDatabase;

    // Amir Temur Square, Tashkent.
    private const LAT = 41.311081;

    private const LNG = 69.279737;

    private function at(float $lat, float $lng, array $attributes = []): Factory
    {
        return Factory::factory()->create(['latitude' => $lat, 'longitude' => $lng, ...$attributes]);
    }

    public function test_nearby_returns_active_located_factories_within_the_radius_nearest_first(): void
    {
        $near = $this->at(41.320000, 69.280000, ['display_name' => 'Near']);        // ~1 km
        $mid = $this->at(41.350000, 69.300000, ['display_name' => 'Mid']);          // ~4.7 km
        $this->at(41.550000, 69.600000, ['display_name' => 'Far']);                 // ~37 km
        $this->at(41.312000, 69.280000, ['display_name' => 'Suspended', 'status' => 'suspended']);
        Factory::factory()->create(['latitude' => null, 'longitude' => null, 'display_name' => 'Unlocated']);
        $deleted = $this->at(41.3115, 69.2800, ['display_name' => 'Deleted']);
        $deleted->delete();

        $data = $this->assertApiSuccess($this->getJson('/api/v1/factories/nearby?latitude='.self::LAT.'&longitude='.self::LNG));

        $this->assertSame(['Near', 'Mid'], array_column($data['factories'], 'display_name'));
        $this->assertSame(10.0, (float) $data['search']['radius_km']);

        $expected = FactoryDirectory::distanceKm(self::LAT, self::LNG, 41.32, 69.28);
        $this->assertEqualsWithDelta($expected, $data['factories'][0]['distance_km'], 0.01);
        $this->assertLessThan($data['factories'][1]['distance_km'], $data['factories'][0]['distance_km']);

        $wide = $this->assertApiSuccess($this->getJson('/api/v1/factories/nearby?latitude='.self::LAT.'&longitude='.self::LNG.'&radius_km=50'));
        $this->assertSame(['Near', 'Mid', 'Far'], array_column($wide['factories'], 'display_name'));

        $narrow = $this->assertApiSuccess($this->getJson('/api/v1/factories/nearby?latitude='.self::LAT.'&longitude='.self::LNG.'&radius_km=0.5'));
        $this->assertSame([], $narrow['factories']);
        $this->assertNotNull($near->id + $mid->id);
    }

    public function test_sql_distance_matches_the_haversine_reference(): void
    {
        $samarkand = $this->at(39.654167, 66.959722);

        $found = (new FactoryDirectory)->nearby(41.311081, 69.279737, 500, 5); // beyond the API limit, directly

        $this->assertSame([$samarkand->id], $found->pluck('id')->all());
        // Tashkent → Samarkand ≈ 270 km great-circle.
        $this->assertEqualsWithDelta(FactoryDirectory::distanceKm(41.311081, 69.279737, 39.654167, 66.959722), (float) $found->first()->distance_km, 0.001);
        $this->assertEqualsWithDelta(270, (float) $found->first()->distance_km, 10);
    }

    public function test_nearby_validation(): void
    {
        foreach ([
            '',
            '?latitude=41.3',
            '?latitude=91&longitude=69',
            '?latitude=41&longitude=181',
            '?latitude=41&longitude=69&radius_km=51',
            '?latitude=41&longitude=69&radius_km=0',
            '?latitude=abc&longitude=69',
        ] as $query) {
            $this->assertApiError($this->getJson('/api/v1/factories/nearby'.$query), 422);
        }
    }

    public function test_public_profile_exposes_only_safe_fields(): void
    {
        $factory = $this->at(41.32, 69.28, ['legal_name' => 'Secret Legal LLC', 'display_name' => 'Public Name']);
        ServiceFactory::new()->for($factory)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(12_000)->create(['name' => 'Carpet washing']);
        ServiceFactory::new()->for($factory)->create(['name' => 'Hidden', 'is_active' => false]);
        $this->employeeOf($factory);

        $data = $this->assertApiSuccess($this->getJson("/api/v1/factories/{$factory->id}"))['factory'];

        $this->assertSame('Public Name', $data['display_name']);
        $this->assertSame([['id' => $data['services'][0]['id'], 'name' => 'Carpet washing', 'description' => null, 'kind' => 'main', 'pricing_unit' => 'sqm', 'price' => 12_000]], $data['services']);
        $this->assertNull($data['rating']);
        $this->assertNull($data['open_now'], 'no schedule yet');

        foreach (['legal_name', 'owner', 'owner_id', 'employees', 'status', 'created_by', 'subscription', 'permissions', 'deleted_at'] as $private) {
            $this->assertArrayNotHasKey($private, $data);
        }
        $json = json_encode($data);
        $this->assertStringNotContainsString('Secret Legal LLC', $json);
        $this->assertStringNotContainsString((string) $factory->owner->phone, $json);
    }

    public function test_the_lowest_square_metre_price_is_shown_and_sorts(): void
    {
        $dear = $this->at(41.32, 69.28, ['display_name' => 'A dear']);
        ServiceFactory::new()->for($dear)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(18_000)->create();
        ServiceFactory::new()->for($dear)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(15_000)->create();
        // None of these is the price of a washed square metre on offer.
        ServiceFactory::new()->for($dear)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(1_000)->create(['is_active' => false]);
        ServiceFactory::new()->for($dear)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(1_100)->create()->delete();
        ServiceFactory::new()->for($dear)->kind(ServiceKind::MAIN, PricingUnit::PIECE)->priced(1_200)->create();
        ServiceFactory::new()->for($dear)->kind(ServiceKind::ADDITIONAL, PricingUnit::SQM)->priced(1_300)->create();
        $this->at(41.32, 69.28, ['display_name' => 'B without a price']);
        $cheap = $this->at(41.32, 69.28, ['display_name' => 'C cheap']);
        $washing = ServiceFactory::new()->for($cheap)->kind(ServiceKind::MAIN, PricingUnit::SQM)->priced(9_000)->create();
        // The earlier price ended.
        app(ChangeServicePrice::class)->handle($washing, 12_000, $cheap->owner);

        $prices = fn (array $factories) => array_column($factories, 'price_per_sqm_from', 'display_name');

        $byName = $this->assertApiSuccess($this->getJson('/api/v1/factories'))['items'];
        $this->assertSame(['A dear' => 15_000, 'B without a price' => null, 'C cheap' => 12_000], $prices($byName));

        $byPrice = $this->assertApiSuccess($this->getJson('/api/v1/factories?sort=price'))['items'];
        $this->assertSame(['C cheap' => 12_000, 'A dear' => 15_000, 'B without a price' => null], $prices($byPrice));

        $nearby = $this->assertApiSuccess($this->getJson('/api/v1/factories/nearby?latitude=41.32&longitude=69.28'))['factories'];
        $this->assertEquals($prices($byName), $prices($nearby));
        $this->assertSame(15_000, $this->assertApiSuccess($this->getJson("/api/v1/factories/{$dear->id}"))['factory']['price_per_sqm_from']);

        $this->assertApiError($this->getJson('/api/v1/factories?sort=rating'), 422);
    }

    public function test_suspended_deleted_or_missing_factories_are_not_found(): void
    {
        $suspended = $this->at(41.32, 69.28, ['status' => 'suspended']);
        $deleted = $this->at(41.32, 69.28);
        $deleted->delete();

        $this->assertApiError($this->getJson("/api/v1/factories/{$suspended->id}"), 404);
        $this->assertApiError($this->getJson("/api/v1/factories/{$deleted->id}"), 404);
        $this->assertApiError($this->getJson('/api/v1/factories/999999'), 404);
        $this->assertApiError($this->getJson('/api/v1/factories/abc'), 404);
    }

    public function test_open_now_uses_the_business_timezone(): void
    {
        $factory = $this->at(41.32, 69.28);
        foreach (range(1, 7) as $day) {
            (new FactoryWorkingHour)->forceFill([
                'factory_id' => $factory->id, 'day_of_week' => $day,
                'opens_at' => $day === 7 ? null : '09:00', 'closes_at' => $day === 7 ? null : '18:00', 'is_closed' => $day === 7,
            ])->save();
        }

        // Monday 2026-09-28 04:30 UTC = 09:30 Tashkent → open.
        $this->travelTo(CarbonImmutable::parse('2026-09-28 04:30:00', 'UTC'));
        $this->assertTrue($this->assertApiSuccess($this->getJson("/api/v1/factories/{$factory->id}"))['factory']['open_now']);

        // Monday 03:30 UTC = 08:30 Tashkent → not yet open (UTC-based logic would say open).
        $this->travelTo(CarbonImmutable::parse('2026-09-28 03:30:00', 'UTC'));
        $this->assertFalse($this->assertApiSuccess($this->getJson("/api/v1/factories/{$factory->id}"))['factory']['open_now']);

        // Monday 13:00 UTC = 18:00 Tashkent → closed (closing time is exclusive).
        $this->travelTo(CarbonImmutable::parse('2026-09-28 13:00:00', 'UTC'));
        $this->assertFalse($this->assertApiSuccess($this->getJson("/api/v1/factories/{$factory->id}"))['factory']['open_now']);

        // Sunday is closed all day.
        $this->travelTo(CarbonImmutable::parse('2026-09-27 07:00:00', 'UTC'));
        $data = $this->assertApiSuccess($this->getJson('/api/v1/factories/nearby?latitude=41.32&longitude=69.28'));
        $this->assertFalse($data['factories'][0]['open_now']);
        $this->assertCount(7, $data['factories'][0]['working_hours']);
    }

    public function test_directory_is_public_even_with_a_token(): void
    {
        $factory = $this->at(41.32, 69.28);

        $this->assertApiSuccess($this->asOwnerOf(Factory::factory()->create())->getJson("/api/v1/factories/{$factory->id}"));
    }
}
