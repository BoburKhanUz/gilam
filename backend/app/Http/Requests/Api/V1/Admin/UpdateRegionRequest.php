<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** PATCH admin/regions/{region} — the region's switch. */
class UpdateRegionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['is_open' => ['required', 'boolean']];
    }
}
