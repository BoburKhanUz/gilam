<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Http\Requests\Api\V1\Concerns\StaffFieldRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH admin/factory-owners/{owner} — identity only. */
class UpdateOwnerRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        /** @var User $owner */
        $owner = $this->route('owner');

        return [
            ...StaffFieldRules::identity(creating: false, ignoreUserId: $owner->id),
            ...self::prohibit([...StaffFieldRules::PROHIBITED, 'password']),
        ];
    }
}
