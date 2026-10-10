<?php

declare(strict_types=1);

namespace App\Domain\Directory;

use App\Enums\FactoryStatus;
use App\Models\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Public factory search. A latitude/longitude bounding box (served by the
 * partial location index) narrows the candidates; the exact great-circle
 * (Haversine) distance then filters and sorts them. PostGIS was evaluated
 * and not needed at this scale (docs/architecture/FACTORY_MANAGEMENT.md §7).
 *
 * A factory *offers* a service category when it has an active, non-deleted
 * service mapped to it with a current price — one definition for the
 * category filter, `from_price` and the catalogue's factories_count
 * (docs/api/v1/service-catalogue.md).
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

    /**
     * Only factories offering the category, each with `category_offer_id`,
     * `category_from_price` and `category_pricing_unit`: its cheapest offer
     * there (ties: display order, then id).
     *
     * @param  Builder<Factory>  $factories
     * @return Builder<Factory>
     */
    public function offering(Builder $factories, int $categoryId): Builder
    {
        $cheapest = fn (string $column) => self::offers($categoryId)
            ->whereColumn('services.factory_id', 'factories.id')
            ->orderBy('service_prices.amount')->orderBy('services.sort_order')->orderBy('services.id')
            ->limit(1)
            ->select($column);

        return $factories
            ->whereExists(self::offers($categoryId)->whereColumn('services.factory_id', 'factories.id')->select(DB::raw(1)))
            ->addSelect([
                'category_from_price' => $cheapest('service_prices.amount'),
                'category_pricing_unit' => $cheapest('services.pricing_unit'),
            ])
            ->selectRaw('CAST(? AS bigint) AS category_offer_id', [$categoryId]);
    }

    /** @return array<int, int> category id → number of visible factories offering it */
    public function offeringCounts(): array
    {
        return self::offers()
            ->whereIn('services.factory_id', $this->visible()->select('factories.id'))
            ->groupBy('services.category_id')
            ->selectRaw('services.category_id, count(distinct services.factory_id) AS factories_count')
            ->pluck('factories_count', 'category_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /** Active, non-deleted, currently priced services mapped to a category (or to the given one). */
    private static function offers(?int $categoryId = null): QueryBuilder
    {
        return DB::table('services')
            ->join('service_prices', fn (JoinClause $join) => $join
                ->on('service_prices.service_id', '=', 'services.id')
                ->whereNull('service_prices.effective_to'))
            ->where('services.is_active', true)
            ->whereNull('services.deleted_at')
            ->when($categoryId,
                fn (QueryBuilder $q, int $id) => $q->where('services.category_id', $id),
                fn (QueryBuilder $q) => $q->whereNotNull('services.category_id'));
    }

    /** @return Collection<int, Factory> nearest first, each with a `distance_km` attribute */
    public function nearby(float $latitude, float $longitude, float $radiusKm, int $limit = 50, ?int $categoryId = null): Collection
    {
        $distance = sprintf(self::DISTANCE_SQL, self::EARTH_RADIUS_KM);
        $latDelta = rad2deg($radiusKm / self::EARTH_RADIUS_KM);

        $inner = $this->visible()
            ->select('factories.*')
            ->selectRaw("{$distance} AS distance_km", [$latitude, $latitude, $longitude])
            ->whereBetween('latitude', [$latitude - $latDelta, $latitude + $latDelta]);

        if ($categoryId !== null) {
            $this->offering($inner, $categoryId);
        }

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
