<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;

/** One row per ISO weekday (Monday = 1); times are factory-local. */
class FactoryWorkingHour extends Model
{
    use BelongsToFactory;

    /** @var list<string> */
    protected $fillable = ['day_of_week', 'opens_at', 'closes_at', 'is_closed'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_closed' => false];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'is_closed' => 'boolean'];
    }
}
