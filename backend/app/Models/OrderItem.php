<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

/**
 * One line of an order (a carpet, a blanket, an add-on, delivery). Carries a
 * snapshot of the service and its price; estimated and final measurements are
 * stored side by side. Created only via App\Domain\Orders\AddOrderItem.
 * Decimal columns are strings (exact); money is integer UZS.
 *
 * @property ServiceKind $kind
 * @property PricingUnit $pricing_unit
 */
class OrderItem extends Model
{
    use BelongsToFactory;

    /** @var list<string> */
    protected $fillable = ['notes', 'sort_order'];

    /** The price snapshot taken when the item was added (also protected by a DB trigger). */
    public const SNAPSHOT = ['factory_id', 'order_id', 'service_id', 'service_price_id', 'service_name', 'kind', 'pricing_unit', 'unit_price'];

    protected static function booted(): void
    {
        static::updating(function (OrderItem $item): void {
            if ($item->isDirty(self::SNAPSHOT)) {
                throw new LogicException('An order item\'s price snapshot is immutable.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => ServiceKind::class,
            'pricing_unit' => PricingUnit::class,
            'unit_price' => 'integer',
            'estimated_length' => 'decimal:2',
            'estimated_width' => 'decimal:2',
            'estimated_quantity' => 'decimal:4',
            'estimated_amount' => 'integer',
            'final_length' => 'decimal:2',
            'final_width' => 'decimal:2',
            'final_quantity' => 'decimal:4',
            'final_amount' => 'integer',
            'measured_at' => 'datetime',
        ];
    }

    public function isMeasured(): bool
    {
        return $this->final_amount !== null;
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Still resolvable after the service is soft-deleted. @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    /** @return BelongsTo<ServicePrice, $this> */
    public function servicePrice(): BelongsTo
    {
        return $this->belongsTo(ServicePrice::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_item_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_item_id');
    }

    /** @return MorphMany<Media, $this> */
    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'model');
    }
}
