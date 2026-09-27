<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingInterval;
use Database\Factories\SubscriptionPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Configured by the Super Admin; price is whole UZS per billing interval. */
class SubscriptionPlan extends Model
{
    /** @use HasFactory<SubscriptionPlanFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'description', 'price', 'billing_interval', 'trial_days', 'limits', 'is_active', 'sort_order'];

    /** @var array<string, mixed> */
    protected $attributes = ['trial_days' => 0, 'limits' => '{}', 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'billing_interval' => BillingInterval::class,
            'trial_days' => 'integer',
            'limits' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
