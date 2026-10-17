<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The two-factor management requests of a signed-in Super Admin (Phase
 * 16b): which proofs each one needs — the current password, a code from the
 * authenticator app, or a recovery code instead of the code.
 */
class TwoFactorRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'store' => ['password' => self::password()],
            'confirm' => ['code' => self::code()],
            'recoveryCodes' => ['password' => self::password(), 'code' => self::code()],
            'disable' => [
                'password' => self::password(),
                'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:16'],
                'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
            ],
            default => [],
        };
    }

    /** @return list<string> */
    private static function password(): array
    {
        return ['required', 'string', 'current_password:sanctum'];
    }

    /** @return list<string> */
    private static function code(): array
    {
        return ['required', 'string', 'max:16'];
    }
}
