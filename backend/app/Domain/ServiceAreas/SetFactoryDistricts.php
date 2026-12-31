<?php

declare(strict_types=1);

namespace App\Domain\ServiceAreas;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The districts a company drives to, in any region. Closed ones may be
 * chosen: that is how a district gets ready to open.
 */
final class SetFactoryDistricts
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<int> $districtIds the whole list */
    public function handle(User $actor, Factory $factory, array $districtIds): void
    {
        DB::transaction(function () use ($actor, $factory, $districtIds) {
            Factory::query()->whereKey($factory->id)->lockForUpdate()->first();
            $changes = $factory->districts()->sync($districtIds);

            if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                $this->audit->record($actor, AuditAction::FACTORY_DISTRICTS_UPDATED, $factory, [
                    'added' => array_values($changes['attached']), 'removed' => array_values($changes['detached']),
                ], factoryId: $factory->id);
            }
        });
    }
}
