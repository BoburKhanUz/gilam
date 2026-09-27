<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerSource;
use App\Enums\CustomerType;
use App\Enums\FactoryCustomerStatus;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A factory's own record of a customer. user_id links an app customer; it is
 * null for phone/walk-in customers of manual orders. Only this factory sees it.
 * source, status and the link are set explicitly by domain code, never
 * mass-assigned; financial totals are derived from orders, never stored.
 *
 * @property CustomerSource $source
 * @property FactoryCustomerStatus $status
 *
 * Test data: Database\Factories\FactoryCustomerFactory::new() — on tenant-owned models
 * `factory()` is the relation to the owning Factory (tenant).
 */
class FactoryCustomer extends Model
{
    use BelongsToFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['name', 'phone', 'email', 'address_line', 'latitude', 'longitude', 'notes'];

    /** @var array<string, mixed> */
    protected $attributes = ['source' => 'manual', 'status' => 'active'];

    protected function casts(): array
    {
        return [
            'source' => CustomerSource::class,
            'status' => FactoryCustomerStatus::class,
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'blocked_at' => 'datetime',
        ];
    }

    public function type(): CustomerType
    {
        return $this->user_id === null ? CustomerType::WALK_IN : CustomerType::REGISTERED;
    }

    public function isBlocked(): bool
    {
        return $this->status === FactoryCustomerStatus::BLOCKED;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
