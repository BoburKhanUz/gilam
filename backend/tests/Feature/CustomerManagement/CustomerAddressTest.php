<?php

namespace Tests\Feature\CustomerManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\CustomerAccount\CustomerAddressBook;
use App\Models\AuditLog;
use App\Models\CustomerAddress;
use App\Models\Factory;
use App\Models\Order;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\TestCase;

class CustomerAddressTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, RefreshDatabase;

    /** @return list<int> ids of the default addresses */
    private function defaults(User $customer): array
    {
        return CustomerAddress::where('customer_profile_id', $customer->customerProfile->id)->where('is_default', true)->pluck('id')->all();
    }

    public function test_the_first_address_becomes_the_default(): void
    {
        $customer = $this->customer();

        $data = $this->assertApiSuccess($this->signedInAs($customer)->postJson('/api/v1/customer/addresses', $this->addressPayload()), 201)['address'];

        $this->assertTrue($data['is_default']);
        $this->assertSame(41.366, $data['latitude']);
        $this->assertSame('Ring twice', $data['delivery_notes']);
        $this->assertSame($customer->customerProfile->id, CustomerAddress::findOrFail($data['id'])->customer_profile_id);
    }

    public function test_multiple_addresses_with_exactly_one_default(): void
    {
        $customer = $this->customer();
        $api = $this->signedInAs($customer);

        $home = $this->assertApiSuccess($api->postJson('/api/v1/customer/addresses', $this->addressPayload()), 201)['address'];
        $work = $this->assertApiSuccess($api->postJson('/api/v1/customer/addresses', $this->addressPayload(['title' => 'Work'])), 201)['address'];
        $this->assertFalse($work['is_default']);
        $this->assertSame([$home['id']], $this->defaults($customer));

        $parents = $this->assertApiSuccess($api->postJson('/api/v1/customer/addresses', $this->addressPayload(['title' => 'Parents', 'is_default' => true])), 201)['address'];
        $this->assertTrue($parents['is_default']);
        $this->assertSame([$parents['id']], $this->defaults($customer));

        $this->assertTrue($this->assertApiSuccess($api->postJson("/api/v1/customer/addresses/{$work['id']}/default"))['address']['is_default']);
        $this->assertSame([$work['id']], $this->defaults($customer));

        $list = $this->assertApiSuccess($api->getJson('/api/v1/customer/addresses'))['addresses'];
        $this->assertSame([$work['id'], $home['id'], $parents['id']], array_column($list, 'id'), 'default first, then oldest');
        $this->assertSame(1, AuditLog::where('action', AuditAction::CUSTOMER_DEFAULT_ADDRESS_CHANGED->value)->count());
    }

    public function test_the_database_allows_only_one_default(): void
    {
        $customer = $this->customer();
        $this->addressOf($customer, default: true);

        $this->expectException(QueryException::class);
        $this->addressOf($customer, default: true);
    }

    public function test_update_keeps_the_default_flag_out_of_reach(): void
    {
        $customer = $this->customer();
        $address = $this->addressOf($customer, ['title' => 'Home'], default: true);

        $data = $this->assertApiSuccess($this->signedInAs($customer)->patchJson("/api/v1/customer/addresses/{$address->id}", [
            'title' => 'Home (new)', 'latitude' => 41.3, 'longitude' => 69.2, 'apartment' => null,
        ]))['address'];
        $this->assertSame('Home (new)', $data['title']);
        $this->assertNull($data['apartment']);

        $this->assertApiError($this->signedInAs($customer)->patchJson("/api/v1/customer/addresses/{$address->id}", ['is_default' => false]), 422)
            ->assertJsonValidationErrors(['is_default'], 'errors');
        $this->assertApiError($this->signedInAs($customer)->patchJson("/api/v1/customer/addresses/{$address->id}", ['latitude' => 41.0]), 422)
            ->assertJsonValidationErrors(['longitude'], 'errors');
        $this->assertApiError($this->signedInAs($customer)->patchJson("/api/v1/customer/addresses/{$address->id}", ['customer_profile_id' => 99]), 422);
        $this->assertTrue($address->fresh()->is_default);

        $log = AuditLog::where('action', AuditAction::CUSTOMER_ADDRESS_UPDATED->value)->sole();
        $this->assertEqualsCanonicalizing(['title', 'latitude', 'longitude', 'apartment'], $log->metadata['fields']);
        $this->assertStringNotContainsString('Home (new)', json_encode($log->metadata));
    }

    public function test_deleting_the_default_promotes_the_oldest_remaining_address(): void
    {
        $customer = $this->customer();
        $first = $this->addressOf($customer);
        $second = $this->addressOf($customer);
        $default = $this->addressOf($customer, default: true);
        $api = $this->signedInAs($customer);

        $this->assertSame($first->id, $this->assertApiSuccess($api->deleteJson("/api/v1/customer/addresses/{$default->id}"))['default_address_id']);
        $this->assertSame([$first->id], $this->defaults($customer));

        // Deleting a non-default address changes nothing about the default.
        $this->assertNull($this->assertApiSuccess($api->deleteJson("/api/v1/customer/addresses/{$second->id}"))['default_address_id']);
        $this->assertSame([$first->id], $this->defaults($customer));

        $this->assertApiSuccess($api->deleteJson("/api/v1/customer/addresses/{$first->id}"));
        $this->assertSame([], $this->defaults($customer));
        $this->assertSame([], $this->assertApiSuccess($api->getJson('/api/v1/customer/addresses'))['addresses']);
    }

    public function test_an_order_keeps_its_address_snapshot_after_deletion(): void
    {
        $customer = $this->customer();
        $address = $this->addressOf($customer, ['address_line' => 'Chilonzor 9, 14'], default: true);
        $factory = Factory::factory()->create();
        $record = FactoryCustomerFactory::new()->for($factory)->forUser($customer)->create();
        $order = $this->newOrder($factory, $record, pickup: true);
        $order->forceFill(['pickup_address_id' => $address->id, 'pickup_address' => $address->toSnapshot($customer->phone)])->save();

        $this->assertApiSuccess($this->signedInAs($customer)->deleteJson("/api/v1/customer/addresses/{$address->id}"));

        $fresh = Order::withoutGlobalScopes()->find($order->id);
        $this->assertNull($fresh->pickup_address_id);
        $this->assertSame('Chilonzor 9, 14', $fresh->pickup_address['address_line']);
    }

    public function test_address_book_is_bounded(): void
    {
        $customer = $this->customer();
        for ($i = 0; $i < CustomerAddressBook::MAX_ADDRESSES; $i++) {
            $this->addressOf($customer);
        }

        $this->assertApiError($this->signedInAs($customer)->postJson('/api/v1/customer/addresses', $this->addressPayload()), 422);
        $this->assertSame(CustomerAddressBook::MAX_ADDRESSES, $customer->customerProfile->addresses()->count());
    }

    public function test_validation(): void
    {
        $customer = $this->customer();
        $api = $this->signedInAs($customer);

        $this->assertApiError($api->postJson('/api/v1/customer/addresses', []), 422)
            ->assertJsonValidationErrors(['title', 'address_line', 'latitude', 'longitude'], 'errors');

        foreach ([
            ['latitude' => 91], ['latitude' => -90.5], ['longitude' => 181], ['longitude' => 'east'],
            ['latitude' => 41.1234567], ['title' => str_repeat('x', 61)], ['floor' => str_repeat('9', 11)],
            ['customer_profile_id' => 1], ['user_id' => 1], ['factory_id' => 1],
        ] as $bad) {
            $this->assertApiError($api->postJson('/api/v1/customer/addresses', $this->addressPayload($bad)), 422);
        }

        $this->assertSame(0, CustomerAddress::count());
    }

    public function test_another_customers_address_is_not_found_on_every_endpoint(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        $bobs = $this->addressOf($bob, ['title' => 'Bob home'], default: true);
        $bobsOther = $this->addressOf($bob);
        $api = $this->signedInAs($alice);

        $this->assertApiError($api->getJson("/api/v1/customer/addresses/{$bobs->id}"), 404);
        $this->assertApiError($api->patchJson("/api/v1/customer/addresses/{$bobs->id}", ['title' => 'Hijacked']), 404);
        $this->assertApiError($api->deleteJson("/api/v1/customer/addresses/{$bobs->id}"), 404);
        $this->assertApiError($api->postJson("/api/v1/customer/addresses/{$bobsOther->id}/default"), 404);
        $this->assertApiError($api->getJson('/api/v1/customer/addresses/abc'), 404);

        $this->assertSame([], $this->assertApiSuccess($api->getJson('/api/v1/customer/addresses'))['addresses']);
        $this->assertSame('Bob home', $bobs->fresh()->title);
        $this->assertTrue($bobs->fresh()->is_default);
        $this->assertFalse($bobsOther->fresh()->is_default);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_policy_is_a_second_layer(): void
    {
        $alice = $this->customer();
        $bobs = $this->addressOf($this->customer());

        $this->assertFalse($alice->can('view', $bobs));
        $this->assertFalse($alice->can('update', $bobs));
        $this->assertTrue($bobs->customerProfile->user->can('delete', $bobs));
    }

    public function test_staff_never_reach_the_address_book(): void
    {
        $customer = $this->customer();
        $address = $this->addressOf($customer);
        $factory = Factory::factory()->create();

        foreach ([$factory->owner, $this->employeeOf($factory)->user] as $staff) {
            $this->assertApiError($this->signedInAs($staff)->getJson('/api/v1/customer/addresses'), 403);
            $this->assertApiError($this->signedInAs($staff)->getJson("/api/v1/customer/addresses/{$address->id}"), 403);
        }
    }
}
