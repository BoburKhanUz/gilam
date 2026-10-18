<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** The second step of a sign-in (Phase 16b): the challenge from POST /auth/login and one proof. */
class TwoFactorChallengeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'challenge' => ['required', 'string', 'max:128'],
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:16'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ];
    }
}
