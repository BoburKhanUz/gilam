<?php

declare(strict_types=1);

namespace App\Domain\Factories;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Profile (business, contact, location) and operational settings (order
 * acceptance, pickup/delivery, minimum order). Status and owner are never
 * changed here.
 */
final class UpdateFactory
{
    public const PROFILE_FIELDS = ['legal_name', 'display_name', 'phone', 'secondary_phone', 'email', 'description',
        'address_line', 'city', 'district', 'latitude', 'longitude'];

    public const SETTINGS_FIELDS = ['accepts_orders', 'accepts_pickup', 'accepts_delivery', 'minimum_order_amount'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function profile(User $actor, Factory $factory, array $data): Factory
    {
        return $this->apply($actor, $factory, array_intersect_key($data, array_flip(self::PROFILE_FIELDS)), AuditAction::FACTORY_PROFILE_UPDATED);
    }

    /** @param array<string, mixed> $data */
    public function settings(User $actor, Factory $factory, array $data): Factory
    {
        return $this->apply($actor, $factory, array_intersect_key($data, array_flip(self::SETTINGS_FIELDS)), AuditAction::FACTORY_SETTINGS_UPDATED);
    }

    /** @param array<string, mixed> $data */
    private function apply(User $actor, Factory $factory, array $data, AuditAction $action): Factory
    {
        return DB::transaction(function () use ($actor, $factory, $data, $action) {
            $factory->fill($data);
            $changes = AuditLogger::changes($factory);

            if ($changes !== []) {
                $factory->save();
                $this->audit->record($actor, $action, $factory, ['changes' => $changes], factoryId: $factory->id);
            }

            return $factory;
        });
    }
}
