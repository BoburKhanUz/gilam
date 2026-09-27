<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\Permission;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Http\Requests\Api\V1\Concerns\StaffFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST organization/employees. The factory and role are never taken from the
 * request (prohibited); the employee joins the owner's resolved factory.
 */
class StoreEmployeeRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        return [
            ...StaffFieldRules::identity(creating: true),
            ...StaffFieldRules::password(),
            'position' => ['nullable', 'string', 'max:100'],
            'hired_on' => ['nullable', 'date_format:Y-m-d'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(Permission::class)],
            ...self::prohibit(array_values(array_diff(StaffFieldRules::PROHIBITED, ['permissions']))),
        ];
    }

    /** @return array<string, mixed> */
    public function account(): array
    {
        return $this->safe()->only(['first_name', 'last_name', 'phone', 'email', 'password']);
    }

    /** @return array<string, mixed> */
    public function profile(): array
    {
        return $this->safe()->only(['position', 'hired_on']);
    }

    /** @return list<Permission> */
    public function grants(): array
    {
        return array_map(fn (string $key) => Permission::from($key), $this->validated('permissions', []));
    }
}
