<?php

declare(strict_types=1);

namespace App\Domain\ServiceAreas;

use App\Domain\Directory\FactoryDirectory;
use App\Models\District;
use App\Models\Region;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** What the Super Admin sees: the switches, the companies ready and the customers waiting. */
final class ServiceAreaOverview
{
    public function __construct(private readonly FactoryDirectory $directory) {}

    /** @return Collection<int, Region> */
    public function regions(): Collection
    {
        return $this->counted(Region::query()->orderBy('sort_order')->get());
    }

    public function region(Region $region): Region
    {
        $this->counted(new Collection([$region]));

        return $region->setRelation('districts', $region->districts()->withCount(['readyFactories', 'waiting'])->get()
            ->each(fn (District $district) => $district->setRelation('region', $region->withoutRelations())));
    }

    public function district(District $district): District
    {
        return $district->loadCount(['readyFactories', 'waiting']);
    }

    /**
     * @param  Collection<int, Region>  $regions
     * @return Collection<int, Region>
     */
    private function counted(Collection $regions): Collection
    {
        $regions->loadCount(['districts', 'districts as open_districts_count' => fn (Builder $q) => $q->where('is_open', true)]);

        // A company serving three districts of a region is one company there.
        $factories = $this->directory->ready()
            ->join('factory_districts', 'factory_districts.factory_id', '=', 'factories.id')
            ->join('districts', 'districts.id', '=', 'factory_districts.district_id')
            ->groupBy('region_id')->selectRaw('region_id, count(distinct factories.id) as total')->toBase()->pluck('total', 'region_id');
        $waiting = DB::table('district_waitlist')->join('districts', 'districts.id', '=', 'district_waitlist.district_id')
            ->groupBy('region_id')->selectRaw('region_id, count(distinct user_id) as total')->pluck('total', 'region_id');

        return $regions->each(fn (Region $region) => $region->setAttribute('ready_factories_count', (int) ($factories[$region->id] ?? 0))
            ->setAttribute('waiting_count', (int) ($waiting[$region->id] ?? 0)));
    }
}
