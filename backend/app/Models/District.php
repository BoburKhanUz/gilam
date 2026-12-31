<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Directory\FactoryDirectory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A tuman or a city of a region. `is_open` is the district's own switch;
 * customers are served only when the region's is on as well (isServed()).
 */
class District extends Model
{
    /** @var list<string> */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'is_city' => 'boolean',
            'is_center' => 'boolean',
            'is_open' => 'boolean',
            'opened_at' => 'datetime',
            'required_factories' => 'integer',
        ];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** The companies that chose the district and can take its orders. @return BelongsToMany<Factory, $this> */
    public function readyFactories(): BelongsToMany
    {
        return $this->belongsToMany(Factory::class, 'factory_districts')->mergeConstraintsFrom((new FactoryDirectory)->ready());
    }

    /** @return BelongsToMany<User, $this> */
    public function waiting(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'district_waitlist');
    }

    /** Both switches are on: the region's and the district's. */
    public function isServed(): bool
    {
        return $this->is_open && $this->region->is_open;
    }

    public function scopeServed(Builder $query): void
    {
        $query->where('is_open', true)->whereHas('region', fn (Builder $q) => $q->where('is_open', true));
    }
}
