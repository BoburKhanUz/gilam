<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Row of the permissions catalog (synced from App\Enums\Permission, which is
 * the source of truth). Exists as a model for employee grants.
 */
class Permission extends Model
{
    protected function casts(): array
    {
        return ['owner_only' => 'boolean'];
    }
}
