<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * status = employment (active/inactive); account.status = login
 * (active/suspended); has_access = both active.
 *
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'hired_on' => $this->hired_on?->toDateString(),
            'status' => $this->status->value,
            'has_access' => $this->isActive() && $this->user->isActive(),
            'account' => new StaffResource($this->user),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('key')->sort()->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
