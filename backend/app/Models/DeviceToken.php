<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An FCM registration token of a signed-in session (Phase 13). Bound to the
 * Sanctum token that registered it, so ending the session removes it. The
 * token value is a credential: never logged, never returned by the API.
 */
class DeviceToken extends Model
{
    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
