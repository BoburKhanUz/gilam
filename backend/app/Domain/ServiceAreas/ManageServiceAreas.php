<?php

declare(strict_types=1);

namespace App\Domain\ServiceAreas;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Jobs\Notifications\NotifyDistrictWaitlist;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The Super Admin's switches (docs/architecture/SERVICE_AREAS.md §2): the
 * region first, then its districts one by one. Closing keeps every order
 * already placed. Whoever waits for a district is told once both are on.
 */
final class ManageServiceAreas
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function setRegionOpen(User $admin, Region $region, bool $open): Region
    {
        return DB::transaction(function () use ($admin, $region, $open) {
            $region = Region::query()->lockForUpdate()->findOrFail($region->id);

            if ($region->is_open !== $open) {
                $region->forceFill(['is_open' => $open, ...($open ? ['opened_at' => now()] : [])])->save();
                $this->audit->record($admin, $open ? AuditAction::REGION_OPENED : AuditAction::REGION_CLOSED, $region, ['region' => $region->code]);

                if ($open) {
                    $region->districts()->where('is_open', true)->pluck('id')->each(fn (int $id) => $this->tellWaiting($id));
                }
            }

            return $region;
        });
    }

    /** @param array{is_open?: bool, required_factories?: int} $data */
    public function updateDistrict(User $admin, District $district, array $data): District
    {
        return DB::transaction(function () use ($admin, $district, $data) {
            // The region first, as in setRegionOpen(): opening both at the same moment tells the waiting too.
            $region = Region::query()->lockForUpdate()->findOrFail($district->region_id);
            $district = District::query()->lockForUpdate()->findOrFail($district->id);
            $name = ['region' => $region->code, 'district' => $district->code];

            if (isset($data['required_factories']) && $data['required_factories'] !== $district->required_factories) {
                $district->forceFill(['required_factories' => $data['required_factories']]);
                $changes = AuditLogger::changes($district);
                $district->save();
                $this->audit->record($admin, AuditAction::DISTRICT_UPDATED, $district, [...$name, 'changes' => $changes]);
            }

            $open = $data['is_open'] ?? $district->is_open;
            if ($district->is_open !== $open) {
                $district->forceFill(['is_open' => $open, ...($open ? ['opened_at' => now()] : [])])->save();
                $this->audit->record($admin, $open ? AuditAction::DISTRICT_OPENED : AuditAction::DISTRICT_CLOSED, $district,
                    [...$name, 'factories' => $district->readyFactories()->count(), 'required_factories' => $district->required_factories]);

                if ($open && $region->is_open) {
                    $this->tellWaiting($district->id);
                }
            }

            return $district->setRelation('region', $region);
        });
    }

    private function tellWaiting(int $districtId): void
    {
        NotifyDistrictWaitlist::dispatch($districtId)->afterCommit();
    }
}
