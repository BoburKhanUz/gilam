<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Account fields of staff users (factory owners and employees). */
final class StaffFieldRules
{
    /** Never settable on a staff account by the client. @var list<string> */
    public const PROHIBITED = ['id', 'role', 'status', 'factory_id', 'owner_id', 'user_id', 'employee_id', 'is_owner',
        'is_admin', 'permissions', 'created_by', 'email_verified_at', 'phone_verified_at'];

    /** @return array<string, list<mixed>> */
    public static function identity(bool $creating, ?int $ignoreUserId = null, string $prefix = ''): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            $prefix.'first_name' => [$required, 'string', 'min:1', 'max:60'],
            $prefix.'last_name' => [$required, 'string', 'min:1', 'max:60'],
            $prefix.'phone' => [$required, 'string', 'regex:'.PhoneNumber::E164_PATTERN,
                Rule::unique('users', 'phone')->ignore($ignoreUserId)],
            $prefix.'email' => ['nullable', 'string', 'email:rfc', 'max:255',
                Rule::unique('users', 'email')->ignore($ignoreUserId)],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function password(string $field = 'password'): array
    {
        return [$field => ['required', 'string', 'max:72', 'confirmed', Password::defaults()]];
    }
}
