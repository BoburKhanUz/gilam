<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Subscriptions\Entitlements;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Enums\FactoryStatus;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Enums\SubscriptionStatus;
use Database\Factories\FactoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The tenant (a carpet-washing business). owner_id, status and the audit
 * columns are set explicitly by platform code, never mass-assigned.
 *
 * @property FactoryStatus $status
 */
class Factory extends Model
{
    /** @use HasFactory<FactoryFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'legal_name', 'display_name', 'phone', 'secondary_phone', 'email', 'description',
        'address_line', 'city', 'district', 'latitude', 'longitude',
        'accepts_orders', 'accepts_pickup', 'accepts_delivery', 'minimum_order_amount',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active', 'accepts_orders' => true, 'accepts_pickup' => false,
        'accepts_delivery' => false, 'minimum_order_amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => FactoryStatus::class,
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'accepts_orders' => 'boolean',
            'accepts_pickup' => 'boolean',
            'accepts_delivery' => 'boolean',
            'minimum_order_amount' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === FactoryStatus::ACTIVE;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * What a square metre costs now, per offered cleaning; the directory
     * compares companies by the lowest one.
     *
     * @return HasManyThrough<ServicePrice, Service, $this>
     */
    public function squareMetrePrices(): HasManyThrough
    {
        return $this->hasManyThrough(ServicePrice::class, Service::class)
            ->whereNull('service_prices.effective_to')
            ->where('services.is_active', true)
            ->where('services.kind', ServiceKind::MAIN->value)
            ->where('services.pricing_unit', PricingUnit::SQM->value);
    }

    /** @return HasMany<FactoryCustomer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(FactoryCustomer::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Loads what rating() needs. */
    public function scopeWithRating(Builder $query): void
    {
        $query->withAvg('reviews as rating_average', 'rating')->withCount('reviews as rating_count');
    }

    /**
     * The average of the customers' stars; null before the first review.
     *
     * @return array{average: float, count: int}|null
     */
    public function rating(): ?array
    {
        return $this->rating_average === null ? null : [
            'average' => round((float) $this->rating_average, 1),
            'count' => (int) $this->rating_count,
        ];
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** @return HasMany<FactoryWorkingHour, $this> */
    public function workingHours(): HasMany
    {
        return $this->hasMany(FactoryWorkingHour::class)->orderBy('day_of_week');
    }

    /** The districts it drives to (App\Domain\ServiceAreas\SetFactoryDistricts). @return BelongsToMany<District, $this> */
    public function districts(): BelongsToMany
    {
        return $this->belongsToMany(District::class, 'factory_districts');
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** The live subscription (at most one — enforced by a unique index). @return HasOne<Subscription, $this> */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->whereIn('status', SubscriptionStatus::live());
    }

    /**
     * The newest term — the live one when there is one (a new term is only
     * created once the previous one ended). For listings; access decisions
     * go through SubscriptionEntitlements.
     *
     * @return HasOne<Subscription, $this>
     */
    public function latestSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany('id');
    }

    /**
     * Customers can place app orders: the owner's switch is on and the
     * subscription is not read-only (decision D10). Eager-load
     * `currentSubscription.plan` when listing factories.
     */
    public function acceptsAppOrders(): bool
    {
        return $this->accepts_orders
            && ! Entitlements::resolve($this->currentSubscription, now(), SubscriptionEntitlements::graceDays())->readOnly();
    }

    /** @return MorphMany<Media, $this> */
    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'model');
    }
}
