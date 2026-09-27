<?php

declare(strict_types=1);

namespace App\Domain\Customers;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\FactoryCustomer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A factory's own customer records. Manual creation never links to (or
 * reveals) a platform account: linking happens only through the customer's
 * own action — see forPlatformCustomer().
 */
final class ManageFactoryCustomer
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data name, phone, notes */
    public function create(User $actor, array $data): FactoryCustomer
    {
        return DB::transaction(function () use ($actor, $data) {
            $customer = new FactoryCustomer(array_intersect_key($data, array_flip(['name', 'phone', 'notes'])));
            $customer->forceFill(['created_by' => $actor->id])->save();
            $this->audit->record($actor, AuditAction::CUSTOMER_CREATED, $customer, ['name' => $customer->name, 'phone' => $customer->phone]);

            return $customer;
        });
    }

    /** @param array<string, mixed> $data name, phone, notes */
    public function update(User $actor, FactoryCustomer $customer, array $data): FactoryCustomer
    {
        return DB::transaction(function () use ($actor, $customer, $data) {
            $customer->fill(array_intersect_key($data, array_flip(['name', 'phone', 'notes'])));
            $changes = AuditLogger::changes($customer);

            if ($changes !== []) {
                $customer->save();
                $this->audit->record($actor, AuditAction::CUSTOMER_UPDATED, $customer, ['changes' => $changes]);
            }

            return $customer;
        });
    }

    /**
     * The factory's record for a platform customer ordering from it (used by
     * the Phase 7 customer order flow). Returns the linked record, or links an
     * unlinked walk-in record with the same phone ONLY if the customer's phone
     * is verified, or creates a new linked record.
     */
    public function forPlatformCustomer(int $factoryId, User $customer): FactoryCustomer
    {
        return DB::transaction(function () use ($factoryId, $customer) {
            $records = FactoryCustomer::withoutGlobalScope('factory')->where('factory_id', $factoryId);

            $linked = (clone $records)->where('user_id', $customer->id)->first();
            if ($linked !== null) {
                return $linked;
            }

            if ($customer->phone_verified_at !== null) {
                $walkIn = (clone $records)->whereNull('user_id')->where('phone', $customer->phone)->lockForUpdate()->first();
                if ($walkIn !== null) {
                    $walkIn->forceFill(['user_id' => $customer->id])->save();

                    return $walkIn;
                }
            }

            $record = new FactoryCustomer(['name' => $customer->name, 'phone' => (string) $customer->phone]);
            $record->forceFill(['factory_id' => $factoryId, 'user_id' => $customer->id, 'created_by' => $customer->id])->save();

            return $record;
        });
    }
}
