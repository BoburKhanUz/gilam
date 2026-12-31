<?php

namespace Tests\Concerns;

use App\Models\District;
use App\Models\Factory;

/** The districts come from the migration, all closed. */
trait OpensDistricts
{
    protected function district(string $region, string $code): District
    {
        return District::query()->with('region')->where('code', $code)
            ->whereRelation('region', 'code', $region)->sole();
    }

    /** Both switches on, without telling anyone. */
    protected function openDistrict(string $region, string $code): District
    {
        $district = $this->district($region, $code);
        $district->region->forceFill(['is_open' => true, 'opened_at' => now()])->save();
        $district->forceFill(['is_open' => true, 'opened_at' => now()])->save();

        return $district;
    }

    protected function serves(Factory $factory, District ...$districts): Factory
    {
        $factory->districts()->attach(array_map(fn (District $d) => $d->id, $districts));

        return $factory;
    }
}
