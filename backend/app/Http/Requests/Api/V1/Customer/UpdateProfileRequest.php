<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Customer;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH customer/profile. Changing the e-mail needs the current password,
 * if the account has one (Telegram sign-in accounts do not).
 * The phone cannot be changed until OTP verification exists (D4);
 * privileged, verification and financial fields are rejected.
 */
class UpdateProfileRequest extends FormRequest
{
    use NormalizesContactInput;

    /** @var list<string> */
    public const PROHIBITED = ['id', 'user_id', 'role', 'status', 'phone', 'password', 'permissions', 'factory_id',
        'owner_id', 'employee_id', 'is_admin', 'phone_verified_at', 'email_verified_at', 'last_login_at',
        'avatar', 'avatar_url', 'orders_count', 'total_paid', 'outstanding', 'balance'];

    public function rules(): array
    {
        $user = $this->user();

        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user?->getKey())],
            'current_password' => [
                Rule::requiredIf(fn () => $user?->password !== null && $this->has('email') && $this->input('email') !== $user?->email),
                'string', 'current_password:sanctum',
            ],
            'preferred_locale' => ['sometimes', 'string', 'in:uz,ru,en'],
            ...self::prohibit(self::PROHIBITED),
        ];
    }

    public function messages(): array
    {
        return [
            'phone.prohibited' => 'The phone number cannot be changed yet: it requires phone verification.',
            '*.prohibited' => 'The :attribute field cannot be set by the client.',
            'current_password.current_password' => 'The current password is incorrect.',
        ];
    }
}
