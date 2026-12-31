<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PreventsDeletion;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One to five stars for a completed order, given once by its customer and
 * never changed; written only by App\Domain\Orders\ReviewOrder.
 */
class Review extends Model
{
    use BelongsToFactory, PreventsDeletion;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['rating' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Reviews are never changed.'));
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
