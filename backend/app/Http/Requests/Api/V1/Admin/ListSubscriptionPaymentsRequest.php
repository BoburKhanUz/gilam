<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\PaymentMethod;
use App\Http\Requests\Api\V1\Organization\ReportPeriodInput;
use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * GET admin/subscription-payments — ?period=&date=&from=&to= (optional; all
 * time without one) &factory_id=&plan_id=<id>|none&method=&per_page=&page=.
 * plan_id=none: payments whose plan was not recorded (before Phase 12, D4).
 */
class ListSubscriptionPaymentsRequest extends FormRequest
{
    use ReportPeriodInput;

    public const PLAN_NOT_RECORDED = 'none';

    public function rules(): array
    {
        return [
            ...$this->periodRules(),
            'factory_id' => ['sometimes', 'integer', Rule::exists('factories', 'id')],
            'plan_id' => ['sometimes', 'string', 'regex:/^(none|[1-9][0-9]{0,18})$/'],
            'method' => ['sometimes', Rule::enum(PaymentMethod::class)],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            $this->periodLengthCheck(),
            function (Validator $validator) {
                $plan = $this->input('plan_id');
                if ($validator->errors()->isEmpty() && is_string($plan) && $plan !== self::PLAN_NOT_RECORDED
                    && ! SubscriptionPlan::query()->whereKey((int) $plan)->exists()) {
                    $validator->errors()->add('plan_id', 'The selected plan id is invalid.');
                }
            },
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 20);
    }
}
