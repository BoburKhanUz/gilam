<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Events\Notifications\OrderHistoryRecorded;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only (also enforced by a PostgreSQL trigger); written only by the
 * order workflow (App\Domain\Orders). metadata: actor_role, event, totals.
 */
class OrderStatusHistory extends Model
{
    use BelongsToFactory;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'from_status' => OrderStatus::class,
            'to_status' => OrderStatus::class,
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Order status history is append-only.'));
        static::deleting(fn () => throw new LogicException('Order status history is append-only.'));
    }

    /** One history row: the only writer used by the workflow. @param array<string, mixed> $metadata */
    public static function record(Order $order, ?OrderStatus $from, OrderStatus $to, ?User $by, ?string $note = null, array $metadata = []): self
    {
        $row = new self;
        $row->forceFill([
            'factory_id' => $order->factory_id,
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $by?->id,
            'note' => $note,
            'metadata' => ['actor_role' => $by?->role->value ?? 'system', ...$metadata],
        ])->save();

        OrderHistoryRecorded::dispatch($row->id);

        return $row;
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
