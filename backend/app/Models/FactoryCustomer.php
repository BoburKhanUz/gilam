<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A factory's own record of a customer. user_id links an app customer; it is
 * null for phone/walk-in customers of manual orders. Only this factory sees it.
 *
 * Test data: Database\Factories\FactoryCustomerFactory::new() — on tenant-owned models
 * `factory()` is the relation to the owning Factory (tenant).
 */
class FactoryCustomer extends Model
{
    use BelongsToFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['name', 'phone', 'notes'];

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
