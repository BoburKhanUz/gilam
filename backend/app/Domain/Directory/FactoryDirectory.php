<?php

declare(strict_types=1);

namespace App\Domain\Directory;

use App\Enums\FactoryStatus;
use App\Models\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Public factory search. A latitude/longitude bounding box (served by the
 * partial location index) narrows the candidates; the exact great-circle
 * (Haversine) distance then filters and sorts them. PostGIS was evaluated
 * and not needed at this scale (docs/architecture/FACTORY_MANAGEMENT.md §7).
 */
final class FactoryDirectory
{
    public const EARTH_RADIUS_KM = 6371.0088;

    private const DISTANCE_SQL = '2 * %1$F * asin(sqrt(
        power(sin(radians(latitude - ?) / 2), 2)
        + cos(radians(?)) * cos(radians(latitude)) * power(sin(radians(longitude - ?) / 2), 2)
    ))';

    /** Publicly visible: active, not deleted, located. */
    public function visible(): Builder
    {
        return Factory::query()
            ->where('status', FactoryStatus::ACTIVE->value)
            ->whereNotNull('latitude');
    }

    /** Visible and taking orders: the companies a district is counted ready by. */
    public function ready(): Builder
    {
        return $this->visible()->where('accepts_orders', true);
    }

    /** Visible and driving to the district; nobody while it is closed. */
    public function serving(int $districtId): Builder
    {
        return $this->visible()->whereHas('districts', fn (Builder $q) => $q->whereKey($districtId)->served());
    }

    /** @return Collection<int, Factory> nearest first, each with a `distance_km` attribute */
    public function nearby(float $latitude, float $longitude, float $radiusKm, int $limit = 50, ?int $districtId = null): Collection
    {
        $distance = sprintf(self::DISTANCE_SQL, self::EARTH_RADIUS_KM);
        $latDelta = rad2deg($radiusKm / self::EARTH_RADIUS_KM);

        $inner = ($districtId === null ? $this->visible() : $this->serving($districtId))
            ->select('factories.*')
            ->selectRaw("{$distance} AS distance_km", [$latitude, $latitude, $longitude])
            ->whereBetween('latitude', [$latitude - $latDelta, $latitude + $latDelta]);

        // Longitude box only where it is well defined (not near the poles or across ±180°).
        $cosLat = cos(deg2rad($latitude));
        if ($cosLat > 0.01) {
            $lngDelta = rad2deg($radiusKm / (self::EARTH_RADIUS_KM * $cosLat));
            if ($longitude - $lngDelta >= -180 && $longitude + $lngDelta <= 180) {
                $inner->whereBetween('longitude', [$longitude - $lngDelta, $longitude + $lngDelta]);
            }
        }

        return Factory::query()
            ->fromSub($inner->toBase(), 'factories')
            ->where('distance_km', '<=', $radiusKm)
            ->orderBy('distance_km')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /** Pure-PHP Haversine, identical formula (used for verification). */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(sqrt($a));
    }
}
