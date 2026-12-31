<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** PATCH admin/districts/{district} — the switch, the number of companies it needs, or both. */
class UpdateDistrictRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'is_open' => ['required_without:required_factories', 'boolean'],
            'required_factories' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    /** @return array{is_open?: bool, required_factories?: int} */
    public function changes(): array
    {
        return [
            ...($this->has('is_open') ? ['is_open' => $this->boolean('is_open')] : []),
            ...($this->has('required_factories') ? ['required_factories' => $this->integer('required_factories')] : []),
        ];
    }
}
