<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use Illuminate\Validation\Rule;

/**
 * `?category_id=` on the public directory: an active catalogue category
 * (unknown or deactivated → 422, so a stale app list is told, not shown
 * an empty page).
 */
trait ServiceCategoryFilter
{
    /** @return array<string, list<mixed>> */
    protected static function categoryRules(): array
    {
        return [
            'category_id' => ['sometimes', 'integer', Rule::exists('service_categories', 'id')->where('is_active', true)],
        ];
    }

    public function categoryId(): ?int
    {
        $id = $this->validated('category_id');

        return $id === null ? null : (int) $id;
    }
}
