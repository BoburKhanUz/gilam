<?php

declare(strict_types=1);

namespace App\Domain\Customers;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\CustomerSource;
use App\Enums\FactoryCustomerStatus;
use App\Models\FactoryCustomer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A factory's own customer records. Manual creation never links to (or
 * reveals) a platform account: linking happens only through the customer's
 * own action — see forPlatformCustomer(). Rules:
 * docs/architecture/CUSTOMER_MANAGEMENT.md.
 */
final class ManageFactoryCustomer
{
    /** What the factory may edit. Status, source, link and money are never among them. */
    public const EDITABLE_FIELDS = ['name', 'phone', 'email', 'address_line', 'latitude', 'longitude', 'notes'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data see EDITABLE_FIELDS */
    public function create(User $actor, array $data): FactoryCustomer
    {
        return DB::transaction(function () use ($actor, $data) {
            $customer = new FactoryCustomer(array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)));
            $customer->forceFill(['source' => CustomerSource::MANUAL, 'created_by' => $actor->id])->save();
            $this->audit->record($actor, AuditAction::CUSTOMER_CREATED, $customer, [
                'name' => $customer->name, 'phone' => $customer->phone, 'source' => CustomerSource::MANUAL->value,
            ]);

            return $customer;
        });
    }

    /** @param array<string, mixed> $data see EDITABLE_FIELDS */
    public function update(User $actor, FactoryCustomer $customer, array $data): FactoryCustomer
    {
        return DB::transaction(function () use ($actor, $customer, $data) {
            $customer->fill(array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)));
            $changes = AuditLogger::changes($customer);

            if ($changes !== []) {
                $customer->save();
                $this->audit->record($actor, AuditAction::CUSTOMER_UPDATED, $customer, ['changes' => $changes]);
            }

            return $customer;
        });
    }

    /** No new orders with this factory; history, payments and balance stay. */
    public function block(User $actor, FactoryCustomer $customer, string $reason): FactoryCustomer
    {
        if ($customer->isBlocked()) {
            throw new DomainRuleViolation('The customer is already blocked.');
        }

        return DB::transaction(function () use ($actor, $customer, $reason) {
            $customer->forceFill([
                'status' => FactoryCustomerStatus::BLOCKED, 'blocked_at' => now(), 'blocked_reason' => $reason,
            ])->save();
            $this->audit->record($actor, AuditAction::CUSTOMER_BLOCKED, $customer, ['reason' => $reason]);

            return $customer;
        });
    }

    public function unblock(User $actor, FactoryCustomer $customer): FactoryCustomer
    {
        if (! $customer->isBlocked()) {
            throw new DomainRuleViolation('The customer is not blocked.');
        }

        return DB::transaction(function () use ($actor, $customer) {
            $customer->forceFill(['status' => FactoryCustomerStatus::ACTIVE, 'blocked_at' => null, 'blocked_reason' => null])->save();
            $this->audit->record($actor, AuditAction::CUSTOMER_UNBLOCKED, $customer);

            return $customer;
        });
    }

    /**
     * The factory's record for a platform customer ordering from it (used by
     * the Phase 8 customer order flow). Returns the linked record, or links an
     * unlinked walk-in record with the same phone ONLY if the customer's phone
     * is verified, or creates a new linked record. Never merges on an
     * unverified phone match.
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
                    $this->audit->record($customer, AuditAction::CUSTOMER_ACCOUNT_LINKED, $walkIn,
                        ['user_id' => $customer->id, 'evidence' => 'verified_phone'], factoryId: $factoryId);

                    return $walkIn;
                }
            }

            $record = new FactoryCustomer(['name' => $customer->name, 'phone' => (string) $customer->phone]);
            $record->forceFill([
                'factory_id' => $factoryId, 'user_id' => $customer->id, 'source' => CustomerSource::APP, 'created_by' => $customer->id,
            ])->save();
            $this->audit->record($customer, AuditAction::CUSTOMER_CREATED, $record,
                ['source' => CustomerSource::APP->value, 'user_id' => $customer->id], factoryId: $factoryId);

            return $record;
        });
    }
}
