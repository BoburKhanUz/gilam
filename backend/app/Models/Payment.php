<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Concerns\PreventsDeletion;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Customer money for an order (revenue side). Recorded only through
 * App\Domain\Payments\RecordPayment; never deleted.
 *
 * @property PaymentType $type
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 */
class Payment extends Model
{
    use BelongsToFactory, PreventsDeletion;

    /** @var list<string> */
    protected $fillable = ['method', 'reference', 'notes'];

    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
