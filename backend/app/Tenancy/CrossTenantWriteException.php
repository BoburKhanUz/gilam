<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** A programming error: code tried to write a record into another tenant. */
final class CrossTenantWriteException extends LogicException
{
    public static function for(Model $model): self
    {
        return new self(sprintf('Refusing to write %s into a factory other than the current tenant.', $model::class));
    }
}
