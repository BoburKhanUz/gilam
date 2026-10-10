<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST admin/service-categories (create) and PATCH …/{category} (update).
 * `code` is fixed once created (lower-case latin, digits, `_`); activation
 * has its own endpoints. `icon_key` names an icon bundled in the apps
 * (they fall back to a generic icon for a key they do not know).
 */
class ServiceCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'code' => $creating
                ? ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,39}$/', Rule::unique('service_categories', 'code')]
                : ['prohibited'],
            'name_uz' => [$required, 'string', 'min:2', 'max:120'],
            'name_ru' => [$required, 'string', 'min:2', 'max:120'],
            'icon_key' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z][a-z0-9_-]{0,59}$/'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }
}
