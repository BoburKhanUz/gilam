<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\Organization\ListRequest;
use Illuminate\Validation\Rule;

/**
 * ?search=&status=active|suspended&plan_id=&per_page= — plan_id (Phase 12,
 * D7): factories whose current (latest) subscription term is on that plan.
 */
class ListFactoriesRequest extends ListRequest
{
    protected array $statuses = ['active', 'suspended'];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'plan_id' => ['sometimes', 'integer', Rule::exists('subscription_plans', 'id')],
        ];
    }
}
