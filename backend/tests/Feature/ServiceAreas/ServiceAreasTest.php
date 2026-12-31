<?php

namespace Tests\Feature\ServiceAreas;

use App\Domain\Audit\AuditAction;
use App\Domain\Orders\PlaceOrder;
use App\Domain\ServiceAreas\DistrictWaitlist;
use App\Enums\OrderSource;
use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Region;
use App\Models\User;
use App\Models\UserNotification;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\Concerns\OpensDistricts;
use Tests\TestCase;

/** docs/architecture/SERVICE_AREAS.md */
class ServiceAreasTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, OpensDistricts, RefreshDatabase;

    private const V1 = '/api/v1';

    /** @return list<int> */
    private function listed(string $query): array
    {
        return array_column($this->assertApiSuccess($this->anonymous()->getJson(self::V1.'/factories?'.$query))['items'], 'id');
    }

    /** @return array<string, mixed> the district as customers see it */
    private function publicDistrict(District $district): array
    {
        $regions = $this->assertApiSuccess($this->anonymous()->getJson(self::V1.'/regions'))['regions'];

        return collect($regions)->flatMap(fn (array $r) => $r['districts'])->firstWhere('id', $district->id);
    }

    private function place(User $customer, array $catalog, array $body): TestResponse
    {
        return $this->signedInAs($customer)->postJson(self::V1."/customer/factories/{$catalog['factory']->id}/orders",
            ['items' => $this->referenceItems($catalog), ...$body]);
    }

    // ---- The list

    public function test_every_region_and_district_is_there_and_closed(): void
    {
        $regions = $this->assertApiSuccess($this->anonymous()->getJson(self::V1.'/regions'))['regions'];
        $districts = collect($regions)->flatMap(fn (array $r) => $r['districts']);

        $this->assertCount(14, $regions);
        $this->assertCount(206, $districts, '175 districts and 31 cities');
        $this->assertCount(31, $districts->where('is_city', true));
        $this->assertCount(206, $districts->where('is_open', false));
        $this->assertSame(['andijan', ['uz' => 'Andijon viloyati', 'ru' => 'Андижанская область'], 16],
            [$regions[0]['code'], $regions[0]['name'], count($regions[0]['districts'])]);
        $this->assertSame([], $districts->filter(fn (array $d) => $d['name']['uz'] === '' || $d['name']['ru'] === '')->all());
        $this->assertSame([5, 3], [$this->district('andijan', 'andijan-city')->required_factories, $this->district('andijan', 'asaka')->required_factories]);
        $this->assertSame(0, District::where('is_center', true)->where('required_factories', '!=', 5)->count());
        $this->assertSame(13 + 12, District::where('is_center', true)->count(), 'one per region, all of Tashkent city');
    }

    // ---- The switches

    public function test_a_district_is_open_only_when_its_region_is_too(): void
    {
        $asaka = $this->district('andijan', 'asaka');
        $admin = User::factory()->superAdmin()->create();
        $patch = fn (string $path, array $body) => $this->assertApiSuccess($this->signedInAs($admin)->patchJson(self::V1.'/admin/'.$path, $body));

        $data = $patch("districts/{$asaka->id}", ['is_open' => true])['district'];
        $this->assertTrue($data['is_open']);
        $this->assertNotNull($data['opened_at']);
        $this->assertFalse($this->publicDistrict($asaka)['is_open'], 'the region is still closed');

        $region = $patch("regions/{$asaka->region_id}", ['is_open' => true])['region'];
        $this->assertTrue($region['is_open']);
        $this->assertSame([16, 1], [$region['districts_count'], $region['open_districts_count']]);
        $this->assertTrue($this->publicDistrict($asaka)['is_open']);
        $this->assertFalse($this->publicDistrict($this->district('andijan', 'marhamat'))['is_open'], 'every district on its own');

        $patch("regions/{$asaka->region_id}", ['is_open' => false]);
        $this->assertFalse($this->publicDistrict($asaka)['is_open']);
        $this->assertTrue($asaka->fresh()->is_open, 'the districts keep their switches');

        // Again the same → nothing to record.
        $patch("regions/{$asaka->region_id}", ['is_open' => false]);
        $this->assertSame([AuditAction::DISTRICT_OPENED->value, AuditAction::REGION_OPENED->value, AuditAction::REGION_CLOSED->value],
            AuditLog::orderBy('id')->pluck('action')->all());
        $this->assertSame(['region' => 'andijan', 'district' => 'asaka', 'factories' => 0, 'required_factories' => 3],
            collect(AuditLog::where('action', AuditAction::DISTRICT_OPENED->value)->sole()->metadata)->sortKeysUsing(
                fn ($a, $b) => array_search($a, ['region', 'district', 'factories', 'required_factories'], true) <=> array_search($b, ['region', 'district', 'factories', 'required_factories'], true))->all());
    }

    public function test_each_district_has_its_own_number_of_companies(): void
    {
        $asaka = $this->district('andijan', 'asaka');
        $api = fn (array $body) => $this->asSuperAdmin()->patchJson(self::V1."/admin/districts/{$asaka->id}", $body);

        $this->assertSame(4, $this->assertApiSuccess($api(['required_factories' => 4]))['district']['required_factories']);
        $this->assertFalse($asaka->fresh()->is_open);
        $this->assertSame([3, 4], AuditLog::where('action', AuditAction::DISTRICT_UPDATED->value)->sole()->metadata['changes']['required_factories']);

        $this->assertApiError($api([]), 422)->assertJsonValidationErrors(['is_open'], 'errors');
        $this->assertApiError($api(['required_factories' => 0]), 422);
        $this->assertApiError($api(['required_factories' => 101]), 422);
    }

    public function test_the_admin_sees_ready_companies_and_waiting_customers(): void
    {
        $asaka = $this->district('andijan', 'asaka');
        $marhamat = $this->district('andijan', 'marhamat');
        $this->serves(Factory::factory()->create(), $asaka, $marhamat);
        $this->serves(Factory::factory()->create(), $asaka);
        $this->serves(Factory::factory()->create(['accepts_orders' => false]), $asaka);
        $this->serves(Factory::factory()->suspended()->create(), $asaka);
        $this->serves(Factory::factory()->create(['latitude' => null, 'longitude' => null]), $asaka);
        $this->serves(tap(Factory::factory()->create())->delete(), $asaka);
        $waitlist = $this->app->make(DistrictWaitlist::class);
        $waitlist->join($first = $this->customer(), $asaka);
        $waitlist->join($first, $marhamat);
        $waitlist->join($this->customer(), $asaka);

        $list = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::V1.'/admin/regions'))['regions'];
        $this->assertCount(14, $list);
        $this->assertSame([2, 2], [$list[0]['factories_count'], $list[0]['waiting_count']], 'each company and customer once');
        $this->assertSame([0, 0], [$list[1]['factories_count'], $list[1]['waiting_count']]);
        $this->assertArrayNotHasKey('districts', $list[0]);

        $districts = collect($this->assertApiSuccess($this->asSuperAdmin()->getJson(self::V1."/admin/regions/{$asaka->region_id}"))['region']['districts'])->keyBy('code');
        $this->assertCount(16, $districts);
        $this->assertSame([2, 2], [$districts['asaka']['factories_count'], $districts['asaka']['waiting_count']]);
        $this->assertSame([1, 1], [$districts['marhamat']['factories_count'], $districts['marhamat']['waiting_count']]);
        $this->assertSame([0, 0], [$districts['andijan']['factories_count'], $districts['andijan']['waiting_count']]);
    }

    // ---- The company's districts

    public function test_a_company_chooses_its_districts(): void
    {
        $factory = Factory::factory()->create();
        $asaka = $this->district('andijan', 'asaka');
        $quva = $this->district('fergana', 'quva');
        $path = self::V1.'/organization/settings/districts';

        $this->assertSame([], $this->assertApiSuccess($this->asOwnerOf($factory)->getJson($path))['district_ids']);
        $this->assertSame([$asaka->id, $quva->id], $this->assertApiSuccess($this->asOwnerOf($factory)
            ->putJson($path, ['district_ids' => [$quva->id, $asaka->id]]))['district_ids'], 'closed ones and other regions too');
        $this->assertSame([$quva->id], $this->assertApiSuccess($this->asOwnerOf($factory)->putJson($path, ['district_ids' => [$quva->id]]))['district_ids']);
        $this->assertApiSuccess($this->asOwnerOf($factory)->putJson($path, ['district_ids' => [$quva->id]]));

        $logs = AuditLog::where('action', AuditAction::FACTORY_DISTRICTS_UPDATED->value)->orderBy('id')->get();
        $this->assertCount(2, $logs, 'no change, no record');
        $this->assertSame([$factory->id, [], [$asaka->id]], [$logs[1]->factory_id, $logs[1]->metadata['added'], $logs[1]->metadata['removed']]);

        $this->assertSame([], $this->assertApiSuccess($this->asOwnerOf($factory)->putJson($path, ['district_ids' => []]))['district_ids']);
        foreach ([[], ['district_ids' => [999999]], ['district_ids' => [$asaka->id, $asaka->id]], ['district_ids' => 'all']] as $body) {
            $this->assertApiError($this->asOwnerOf($factory)->putJson($path, $body), 422);
        }
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::SETTINGS_VIEW])->putJson($path, ['district_ids' => []]), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::SETTINGS_VIEW])->getJson($path));
    }

    // ---- What a customer is shown

    public function test_only_companies_serving_an_open_district_are_listed(): void
    {
        $asaka = $this->openDistrict('andijan', 'asaka');
        $marhamat = $this->district('andijan', 'marhamat');
        $here = $this->serves(Factory::factory()->create(['latitude' => 40.64, 'longitude' => 72.24]), $asaka, $marhamat);
        $neighbour = Factory::factory()->create(['latitude' => 40.65, 'longitude' => 72.25]);

        $this->assertSame([$here->id], $this->listed("district_id={$asaka->id}"));
        $this->assertSame([], $this->listed("district_id={$marhamat->id}"), 'closed, although a company serves it');
        $this->assertEqualsCanonicalizing([$here->id, $neighbour->id], $this->listed('sort=price'), 'no district asked: the whole directory');

        $near = fn (string $more) => array_column($this->assertApiSuccess($this->anonymous()
            ->getJson(self::V1."/factories/nearby?latitude=40.64&longitude=72.24{$more}"))['factories'], 'id');
        $this->assertSame([$here->id, $neighbour->id], $near(''));
        $this->assertSame([$here->id], $near("&district_id={$asaka->id}"));

        Region::whereKey($asaka->region_id)->update(['is_open' => false]);
        $this->assertSame([], $this->listed("district_id={$asaka->id}"), 'the region was closed');
        $this->assertSame([], $near("&district_id={$asaka->id}"));

        $this->assertApiError($this->anonymous()->getJson(self::V1.'/factories?district_id=999999'), 422);
        $this->assertApiError($this->anonymous()->getJson(self::V1.'/factories/nearby?latitude=40&longitude=72&district_id=999999'), 422);
    }

    // ---- The order

    public function test_an_order_goes_only_to_an_open_district_the_company_serves(): void
    {
        $catalog = $this->factoryWithCatalog();
        $asaka = $this->district('andijan', 'asaka');
        $customer = $this->customer();
        $home = $this->addressOf($customer, ['district_id' => $asaka->id]);
        $this->serves($catalog['factory'], $asaka);

        foreach (['pickup', 'delivery'] as $leg) {
            $body = ["{$leg}_required" => true, "{$leg}_address_id" => $home->id];
            $this->assertApiError($this->place($customer, $catalog, $body), 422)->assertJsonPath('code', 'district_not_open');
        }
        $this->openDistrict('andijan', 'asaka');
        $body = ['pickup_required' => true, 'pickup_address_id' => $home->id];
        $this->assertApiSuccess($this->place($customer, $catalog, $body), 201);

        $quva = $this->openDistrict('fergana', 'quva');
        $parents = $this->addressOf($customer, ['district_id' => $quva->id]);
        $this->assertApiError($this->place($customer, $catalog, [...$body, 'delivery_required' => true, 'delivery_address_id' => $parents->id]), 422)
            ->assertJsonPath('code', 'district_not_served');
        $this->assertSame(1, Order::withoutGlobalScopes()->count());
        $this->assertSame(1, FactoryCustomer::withoutGlobalScopes()->count());

        // Brought to the company by the customer: no address, no district.
        $this->assertApiSuccess($this->place($customer, $catalog, []), 201);
        // Saved before districts existed.
        $old = $this->addressOf($customer);
        $withOld = ['pickup_required' => true, 'pickup_address_id' => $old->id];
        $this->assertApiSuccess($this->place($customer, $catalog, $withOld), 201);
        config(['platform.service_areas.district_required' => true]);
        $this->assertApiError($this->place($customer, $catalog, $withOld), 422)->assertJsonPath('code', 'district_required');
        $this->assertApiSuccess($this->place($customer, $catalog, []), 201);
    }

    public function test_staff_take_their_own_orders_anywhere(): void
    {
        $catalog = $this->factoryWithCatalog();
        $order = $this->app->make(PlaceOrder::class)->handle(FactoryCustomerFactory::new()->for($catalog['factory'])->create(), OrderSource::MANUAL,
            $catalog['factory']->owner, $this->referenceItems($catalog),
            ['pickup_required' => true, 'pickup_address' => ['address_line' => 'Quva'], 'pickup_district_id' => $this->district('fergana', 'quva')->id]);

        $this->assertSame('pending', $order->status->value);
    }

    public function test_an_address_keeps_its_district(): void
    {
        $customer = $this->customer();
        $asaka = $this->district('andijan', 'asaka');
        $path = self::V1.'/customer/addresses';

        $saved = $this->assertApiSuccess($this->signedInAs($customer)->postJson($path, $this->addressPayload(['district_id' => $asaka->id])), 201)['address'];
        $this->assertSame($asaka->id, $saved['district_id']);
        $quva = $this->district('fergana', 'quva');
        $this->assertSame($quva->id, $this->assertApiSuccess($this->signedInAs($customer)->patchJson("{$path}/{$saved['id']}", ['district_id' => $quva->id]))['address']['district_id']);
        $this->assertNull($this->assertApiSuccess($this->signedInAs($customer)->postJson($path, $this->addressPayload()), 201)['address']['district_id']);
        $this->assertApiError($this->signedInAs($customer)->postJson($path, $this->addressPayload(['district_id' => 999999])), 422);
    }

    // ---- "Tell me when it opens"

    public function test_a_waiting_customer_is_told_once_both_switches_are_on(): void
    {
        $asaka = $this->district('andijan', 'asaka');
        $marhamat = $this->district('andijan', 'marhamat');
        $customer = $this->customer();
        $suspended = $this->customer();
        $path = self::V1.'/customer/district-waitlist';
        foreach ([$asaka, $asaka, $marhamat] as $district) {
            $this->assertApiSuccess($this->signedInAs($customer)->postJson("{$path}/{$district->id}"), 201);
        }
        $this->app->make(DistrictWaitlist::class)->join($suspended, $asaka);
        $suspended->forceFill(['status' => UserStatus::SUSPENDED])->save();
        $this->assertSame([$asaka->id, $marhamat->id], $this->assertApiSuccess($this->signedInAs($customer)->getJson($path))['district_ids']);

        $admin = User::factory()->superAdmin()->create();
        $switch = fn (string $what, bool $open) => $this->assertApiSuccess($this->signedInAs($admin)->patchJson(self::V1."/admin/{$what}", ['is_open' => $open]));
        $switch("districts/{$asaka->id}", true);
        $this->assertSame(0, UserNotification::count(), 'the region is still closed');

        $switch("regions/{$asaka->region_id}", true);
        $told = UserNotification::sole();
        $this->assertSame([$customer->id, 'district.opened'], [(int) $told->notifiable_id, $told->type]);
        $this->assertEquals(['district_id' => $asaka->id, 'district_uz' => 'Asaka tumani', 'district_ru' => 'Асакинский район'], $told->data);
        $this->assertSame([$marhamat->id], $this->assertApiSuccess($this->signedInAs($customer)->getJson($path))['district_ids']);
        $this->assertSame([], $this->app->make(DistrictWaitlist::class)->of($suspended), 'off the list without a message');

        $switch("districts/{$marhamat->id}", true);
        $this->assertSame(2, UserNotification::count(), 'the region was open already');
        $switch("districts/{$asaka->id}", false);
        $switch("districts/{$asaka->id}", true);
        $this->assertSame(2, UserNotification::count(), 'nobody is told twice');
    }

    public function test_the_waiting_list_can_be_left_and_is_only_for_closed_districts(): void
    {
        $customer = $this->customer();
        $asaka = $this->district('andijan', 'asaka');
        $other = $this->customer();
        $waitlist = $this->app->make(DistrictWaitlist::class);
        $waitlist->join($customer, $asaka);
        $waitlist->join($other, $asaka);

        $path = self::V1."/customer/district-waitlist/{$asaka->id}";
        $this->assertSame([], $this->assertApiSuccess($this->signedInAs($customer)->deleteJson($path))['district_ids']);
        $this->assertSame([$asaka->id], $waitlist->of($other), 'only my own');

        $this->openDistrict('andijan', 'asaka');
        $this->assertApiError($this->signedInAs($customer)->postJson($path), 422)->assertJsonPath('code', 'district_already_open');
        $this->assertApiError($this->signedInAs($customer)->postJson(self::V1.'/customer/district-waitlist/999999'), 404);
    }

    public function test_a_district_closed_again_meanwhile_tells_nobody(): void
    {
        $asaka = $this->district('andijan', 'asaka');
        $waitlist = $this->app->make(DistrictWaitlist::class);
        $waitlist->join($customer = $this->customer(), $asaka);

        $this->assertSame(0, $waitlist->notify($asaka));
        $this->assertSame([$asaka->id], $waitlist->of($customer));
    }
}
