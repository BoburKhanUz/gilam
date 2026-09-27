<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Records that are part of the financial/operational history (orders,
 * payments, price history) are never deleted — they are cancelled, refunded
 * or closed instead (docs/database/DATABASE_DESIGN.md §5).
 */
trait PreventsDeletion
{
    public static function bootPreventsDeletion(): void
    {
        static::deleting(function (Model $model): never {
            throw new LogicException(class_basename($model).' records are never deleted.');
        });
    }
}
