<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Factory;
use Illuminate\Http\Request;

/**
 * Super Admin view: the factory plus its owner account and headcount.
 *
 * @mixin Factory
 */
class AdminFactoryResource extends FactoryResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'owner' => new StaffResource($this->whenLoaded('owner')),
            'employees_count' => $this->whenCounted('employees'),
        ];
    }
}
