<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\CustomerAddress;
use App\Models\User;

/**
 * A customer's address book is private to that customer (Super Admin via
 * Gate::before). Factories never read it; orders carry their own snapshot.
 */
class CustomerAddressPolicy
{
    public function view(User $user, CustomerAddress $address): bool
    {
        return $this->owns($user, $address);
    }

    public function update(User $user, CustomerAddress $address): bool
    {
        return $this->owns($user, $address);
    }

    public function delete(User $user, CustomerAddress $address): bool
    {
        return $this->owns($user, $address);
    }

    private function owns(User $user, CustomerAddress $address): bool
    {
        return $user->role === UserRole::CUSTOMER
            && $address->customerProfile?->user_id === $user->id;
    }
}
