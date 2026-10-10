<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ServiceCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A platform-wide kind of service ("Gilam yuvish" / "Стирка ковров"), set by
 * the Super Admin. Factories map their own services to it so the customer app
 * can list everyone offering the same thing. Never deleted, only deactivated.
 */
class ServiceCategory extends Model
{
    /** @use HasFactory<ServiceCategoryFactory> */
    use HasFactory;

    public const LOCALES = ['uz', 'ru'];

    public const DEFAULT_LOCALE = 'uz';

    /** @var list<string> */
    protected $fillable = ['code', 'name_uz', 'name_ru', 'icon_key', 'sort_order'];

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'category_id');
    }

    /** The name in `uz` or `ru` (anything else falls back to `uz`). */
    public function nameIn(string $locale): string
    {
        return $locale === 'ru' ? $this->name_ru : $this->name_uz;
    }
}
