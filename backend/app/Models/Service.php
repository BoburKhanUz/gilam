<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something a factory sells: a cleaning (main), an add-on (additional) or
 * pickup/delivery. Prices live in the append-only service_prices history.
 *
 * @property ServiceKind $kind
 * @property PricingUnit $pricing_unit
 *
 * Test data: Database\Factories\ServiceFactory::new() — on tenant-owned models
 * `factory()` is the relation to the owning Factory (tenant).
 */
class Service extends Model
{
    use BelongsToFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['name', 'description', 'kind', 'pricing_unit', 'is_active', 'sort_order'];

    /**
     * Mirrors the column defaults so a freshly created service is usable in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'kind' => ServiceKind::class,
            'pricing_unit' => PricingUnit::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<ServicePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class)->orderBy('effective_from')->orderBy('id');
    }

    /** The single open price row. @return HasOne<ServicePrice, $this> */
    public function currentPrice(): HasOne
    {
        return $this->hasOne(ServicePrice::class)->whereNull('effective_to');
    }
}
