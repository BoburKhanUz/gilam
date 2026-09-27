<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\StaffFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/** A new password set for someone else's staff account (all their sessions end). */
class ResetPasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return StaffFieldRules::password();
    }
}
