<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT organization/employees/{employee}/permissions — the complete new grant
 * set ([] removes all). Owner-only permissions are refused by the action.
 */
class SyncPermissionsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(Permission::class)],
        ];
    }

    /** @return list<Permission> */
    public function grants(): array
    {
        return array_map(fn (string $key) => Permission::from($key), $this->validated('permissions'));
    }
}
