<?php

namespace Tests\Concerns;

use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\User;
use Database\Factories\CustomerAddressFactory;

/** Platform customers with profiles and addresses. */
trait BuildsCustomers
{
    protected function customer(array $attributes = []): User
    {
        $user = User::factory()->customer()->create($attributes);
        CustomerProfile::factory()->for($user)->create();

        return $user->load('customerProfile');
    }

    protected function addressOf(User $customer, array $attributes = [], bool $default = false): CustomerAddress
    {
        $address = CustomerAddressFactory::new()->for($customer->customerProfile)->create($attributes);

        if ($default) {
            $address->forceFill(['is_default' => true])->save();
        }

        return $address;
    }

    /** @return array<string, mixed> */
    protected function addressPayload(array $overrides = []): array
    {
        return [
            'title' => 'Home',
            'address_line' => 'Tashkent, Yunusobod 4, house 12',
            'apartment' => '34',
            'entrance' => '2',
            'floor' => '5',
            'latitude' => 41.366,
            'longitude' => 69.289,
            'delivery_notes' => 'Ring twice',
            ...$overrides,
        ];
    }
}
