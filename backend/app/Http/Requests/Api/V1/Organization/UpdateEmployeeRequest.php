<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Http\Requests\Api\V1\Concerns\StaffFieldRules;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH organization/employees/{employee}. Status, password and permissions
 * have their own endpoints and are rejected here.
 */
class UpdateEmployeeRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');

        return [
            ...StaffFieldRules::identity(creating: false, ignoreUserId: $employee->user_id),
            'position' => ['sometimes', 'nullable', 'string', 'max:100'],
            'hired_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            ...self::prohibit([...StaffFieldRules::PROHIBITED, 'password']),
        ];
    }
}
