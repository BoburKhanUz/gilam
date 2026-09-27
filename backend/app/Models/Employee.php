<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmployeeStatus;
use App\Enums\Permission as PermissionAbility;
use App\Tenancy\BelongsToFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A user working for one factory. Created and managed only by that factory's
 * owner; has only explicitly granted permissions (none by default).
 *
 * @property EmployeeStatus $status
 *
 * Test data: Database\Factories\EmployeeFactory::new() — on tenant-owned models
 * `factory()` is the relation to the owning Factory (tenant).
 */
class Employee extends Model
{
    use BelongsToFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['position', 'hired_on'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'status' => EmployeeStatus::class,
            'hired_on' => 'date',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === EmployeeStatus::ACTIVE;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'employee_permissions')->withPivot('granted_by', 'created_at');
    }

    /** @return list<PermissionAbility> granted permissions known to the application */
    public function grantedPermissions(): array
    {
        return array_values(array_filter(
            $this->permissions->map(fn (Permission $permission) => PermissionAbility::tryFrom($permission->key))->all()
        ));
    }
}
