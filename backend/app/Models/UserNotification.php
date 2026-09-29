<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A stored notification (Phase 13): one recipient, one event. `type` is a
 * NotificationType value, `data` its parameters; texts are rendered from
 * them (PHASE_13_NOTIFICATIONS_INTEGRATIONS.md D7).
 */
class UserNotification extends DatabaseNotification
{
    protected $table = 'notifications';

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    /** @param Builder<self> $query */
    public function scopeFor(Builder $query, User $user): void
    {
        $query->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->getKey());
    }

    /** @return BelongsTo<Factory, $this> */
    public function factory(): BelongsTo
    {
        return $this->belongsTo(Factory::class)->withTrashed();
    }
}
