<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PreventsDeletion;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One price period of a service (append-only history). Changed only through
 * App\Domain\Pricing\ChangeServicePrice; order items snapshot these rows.
 */
class ServicePrice extends Model
{
    use BelongsToFactory, PreventsDeletion;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }
}
