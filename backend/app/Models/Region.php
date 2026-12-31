<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A viloyat, Tashkent city or Karakalpakstan. Rows come from the migration;
 * `is_open` changes only through App\Domain\ServiceAreas\ManageServiceAreas.
 */
class Region extends Model
{
    /** @var list<string> */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'opened_at' => 'datetime'];
    }

    /** @return HasMany<District, $this> */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class)->orderBy('sort_order');
    }
}
