<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Directory\FactoryDirectory;
use App\Models\ServiceCategory;
use Illuminate\Support\Facades\Cache;

/**
 * The public service catalogue the customer app browses: active categories
 * in display order, each named in the caller's language with the number of
 * visible factories offering it (FactoryDirectory::offering). Cached per
 * language for CACHE_TTL_SECONDS; catalogue and service-mapping changes
 * clear it at once, other changes (prices, activation, factory status)
 * show within the TTL (docs/api/v1/service-catalogue.md).
 */
final class ServiceCatalogue
{
    public const CACHE_TTL_SECONDS = 60;

    private const CACHE_KEY = 'service-catalogue:v1:%s';

    public function __construct(private readonly FactoryDirectory $directory) {}

    /** @return list<array{id: int, code: string, name: string, icon_key: string|null, factories_count: int}> */
    public function publicList(string $locale): array
    {
        $locale = in_array($locale, ServiceCategory::LOCALES, true) ? $locale : ServiceCategory::DEFAULT_LOCALE;

        return Cache::remember(sprintf(self::CACHE_KEY, $locale), self::CACHE_TTL_SECONDS, function () use ($locale) {
            $counts = $this->directory->offeringCounts();

            return ServiceCategory::query()->active()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (ServiceCategory $category) => [
                    'id' => $category->id,
                    'code' => $category->code,
                    'name' => $category->nameIn($locale),
                    'icon_key' => $category->icon_key,
                    'factories_count' => $counts[$category->id] ?? 0,
                ])
                ->values()->all();
        });
    }

    public function forget(): void
    {
        foreach (ServiceCategory::LOCALES as $locale) {
            Cache::forget(sprintf(self::CACHE_KEY, $locale));
        }
    }
}
