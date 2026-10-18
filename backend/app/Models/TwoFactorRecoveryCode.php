<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One single-use recovery code of a Super Admin (Phase 16b): only the hash
 * is stored; `used_at` marks it spent.
 *
 * @property string $code_hash
 */
class TwoFactorRecoveryCode extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['code_hash'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
