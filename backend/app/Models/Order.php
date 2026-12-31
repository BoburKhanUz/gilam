<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\OrderPaymentState;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * Money columns are whole UZS. Totals and paid_amount are written only by
 * domain code (PricingEngine via the order actions, RecordPayment);
 * remaining_amount (≥ 0) and credit_amount (owed back, ≥ 0) are generated
 * columns. Calculations are immutable once finally priced (DB trigger).
 * Orders are never deleted — they are cancelled.
 *
 * @property OrderStatus $status
 * @property OrderSource $source
 *
 * Test data: Database\Factories\OrderFactory::new() — on tenant-owned models
 * `factory()` is the relation to the owning Factory (tenant).
 */
class Order extends Model
{
    use BelongsToFactory, PreventsDeletion;

    /** @var list<string> */
    protected $fillable = [
        'source', 'pickup_required', 'delivery_required',
        'pickup_address', 'delivery_address', 'pickup_address_id', 'delivery_address_id',
        'customer_note', 'internal_note',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending', 'pickup_required' => false, 'delivery_required' => false,
        'estimated_subtotal' => 0, 'estimated_additional_total' => 0, 'estimated_delivery_total' => 0,
        'estimated_discount' => 0, 'estimated_total' => 0, 'paid_amount' => 0,
        'minimum_order_amount' => 0, 'estimated_minimum_adjustment' => 0,
    ];

    protected function casts(): array
    {
        $money = array_fill_keys([
            'estimated_subtotal', 'estimated_additional_total', 'estimated_delivery_total', 'estimated_discount', 'estimated_total',
            'final_subtotal', 'final_additional_total', 'final_delivery_total', 'final_discount', 'final_total',
            'discount_value', 'paid_amount', 'remaining_amount', 'credit_amount',
            'minimum_order_amount', 'estimated_minimum_adjustment', 'final_minimum_adjustment',
        ], 'integer');

        return $money + [
            'status' => OrderStatus::class,
            'source' => OrderSource::class,
            'discount_type' => DiscountType::class,
            'pickup_required' => 'boolean',
            'delivery_required' => 'boolean',
            'pickup_address' => 'array',
            'delivery_address' => 'array',
            'final_priced_at' => 'datetime',
            'final_confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->order_number ??= self::nextOrderNumber();
        });
    }

    /** GW-2026-000001 — prefix, year, global PostgreSQL sequence. */
    public static function nextOrderNumber(): string
    {
        $sequence = (int) DB::selectOne("SELECT nextval('order_number_seq') AS value")->value;

        return sprintf('%s-%d-%06d', config('platform.orders.number_prefix'), now()->year, $sequence);
    }

    public function isFinallyPriced(): bool
    {
        return $this->final_total !== null;
    }

    /**
     * The amount the customer owes: the final total once priced, the estimate
     * before — and nothing once cancelled or rejected (PRICING_ENGINE.md §8,
     * ORDER_MANAGEMENT.md O4). Mirrors the generated remaining/credit columns.
     */
    public function payableTotal(): int
    {
        if (in_array($this->status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true)) {
            return 0;
        }

        return $this->final_total ?? $this->estimated_total;
    }

    /**
     * The payment state the clients show (PRICING_ENGINE.md §8). None for a
     * cancelled or rejected order nothing was paid on: it owes nothing and
     * was not paid either (FINAL_SYSTEM_CHECK.md C7). Money paid on one
     * stays `overpaid`, the credit to refund.
     */
    public function paymentState(): ?OrderPaymentState
    {
        $paid = (int) $this->paid_amount;
        if ($paid === 0 && in_array($this->status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true)) {
            return null;
        }

        return OrderPaymentState::of($this->payableTotal(), $paid);
    }

    public function isFinalConfirmed(): bool
    {
        return $this->final_confirmed_at !== null;
    }

    /** Orders placed by this platform customer (through any factory's customer record). */
    public function scopeForCustomer(Builder $query, User $customer): void
    {
        $query->whereHas('factoryCustomer', fn (Builder $q) => $q->withTrashed()->where('user_id', $customer->getKey()));
    }

    /** @return BelongsTo<FactoryCustomer, $this> */
    public function factoryCustomer(): BelongsTo
    {
        return $this->belongsTo(FactoryCustomer::class)->withTrashed();
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /** The customer's stars once completed (at most one — unique in the database). @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }
}
