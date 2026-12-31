<?php

declare(strict_types=1);

namespace App\Domain\CustomerAccount;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A customer's private address book (docs/architecture/CUSTOMER_MANAGEMENT.md §6):
 * at most MAX_ADDRESSES; exactly one default whenever any address exists;
 * the first address becomes the default; deleting the default promotes the
 * oldest remaining address. Every change locks the profile row so concurrent
 * requests cannot produce two defaults (also guaranteed by a unique index).
 */
final class CustomerAddressBook
{
    public const MAX_ADDRESSES = 20;

    public const FIELDS = ['district_id', 'title', 'address_line', 'apartment', 'entrance', 'floor', 'latitude', 'longitude', 'delivery_notes'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data FIELDS + is_default */
    public function create(User $customer, CustomerProfile $profile, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $profile, $data) {
            $this->lock($profile);
            $count = $profile->addresses()->count();

            if ($count >= self::MAX_ADDRESSES) {
                throw new DomainRuleViolation('An address book holds at most '.self::MAX_ADDRESSES.' addresses.');
            }

            $makeDefault = $count === 0 || (bool) ($data['is_default'] ?? false);

            if ($makeDefault) {
                $profile->addresses()->where('is_default', true)->update(['is_default' => false]);
            }

            $address = $profile->addresses()->make(array_intersect_key($data, array_flip(self::FIELDS)));
            $address->forceFill(['is_default' => $makeDefault])->save();

            $this->audit->record($customer, AuditAction::CUSTOMER_ADDRESS_CREATED, $address, ['is_default' => $makeDefault]);

            return $address;
        });
    }

    /** @param array<string, mixed> $data FIELDS */
    public function update(User $customer, CustomerAddress $address, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address, $data) {
            $address->fill(array_intersect_key($data, array_flip(self::FIELDS)));
            $changed = array_keys($address->getDirty());

            if ($changed !== []) {
                $address->save();
                $this->audit->record($customer, AuditAction::CUSTOMER_ADDRESS_UPDATED, $address, ['fields' => $changed]);
            }

            return $address;
        });
    }

    public function makeDefault(User $customer, CustomerAddress $address): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address) {
            $this->lock($address->customerProfile);

            if (! $address->is_default) {
                CustomerAddress::query()->where('customer_profile_id', $address->customer_profile_id)
                    ->where('is_default', true)->update(['is_default' => false]);
                $address->forceFill(['is_default' => true])->save();
                $this->audit->record($customer, AuditAction::CUSTOMER_DEFAULT_ADDRESS_CHANGED, $address);
            }

            return $address;
        });
    }

    /** Orders keep their own snapshot; pickup/delivery_address_id become null. */
    public function delete(User $customer, CustomerAddress $address): ?CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address) {
            $profile = $address->customerProfile;
            $this->lock($profile);
            $wasDefault = $address->is_default;
            $address->delete();

            $promoted = null;
            if ($wasDefault) {
                $promoted = $profile->addresses()->orderBy('id')->first();
                $promoted?->forceFill(['is_default' => true])->save();
            }

            $this->audit->record($customer, AuditAction::CUSTOMER_ADDRESS_DELETED, $address, [
                'was_default' => $wasDefault, 'promoted_address_id' => $promoted?->id,
            ]);

            return $promoted;
        });
    }

    private function lock(CustomerProfile $profile): void
    {
        CustomerProfile::query()->whereKey($profile->id)->lockForUpdate()->first();
    }
}
