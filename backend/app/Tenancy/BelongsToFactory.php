<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every tenant-owned model. While a tenant context is active (organization
 * requests), queries only ever see that factory's rows, new rows get its
 * factory_id, and writes naming another factory are refused. Without a tenant
 * context (customer, super admin, jobs) callers must scope explicitly —
 * customer access goes through ownership policies.
 *
 * @mixin Model
 */
trait BelongsToFactory
{
    public static function bootBelongsToFactory(): void
    {
        static::addGlobalScope('factory', function (Builder $query): void {
            $context = app(TenantContext::class);

            if ($context->hasFactory()) {
                $query->where($query->qualifyColumn('factory_id'), $context->factoryId());
            }
        });

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if (! $context->hasFactory()) {
                return;
            }

            if ($model->getAttribute('factory_id') === null) {
                $model->setAttribute('factory_id', $context->factoryId());
            } elseif ((int) $model->getAttribute('factory_id') !== $context->factoryId()) {
                throw CrossTenantWriteException::for($model);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('factory_id') && $model->getOriginal('factory_id') !== null) {
                throw CrossTenantWriteException::for($model);
            }
        });
    }

    /** @return BelongsTo<Factory, $this> */
    public function factory(): BelongsTo
    {
        return $this->belongsTo(Factory::class);
    }
}
