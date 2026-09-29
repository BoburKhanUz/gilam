<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** POST admin/factories/{factory}/subscription/cancel — at period end unless `immediately`. */
class CancelSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['immediately' => ['sometimes', 'boolean:strict']];
    }

    public function immediately(): bool
    {
        return $this->validated('immediately', false) === true;
    }
}
