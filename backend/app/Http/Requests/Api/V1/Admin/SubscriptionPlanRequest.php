<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\BillingInterval;
use App\Enums\PlanFeature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST admin/subscription-plans (create) and PATCH …/{plan} (update).
 * `features` holds catalogue keys only (SUBSCRIPTION_SAAS.md §6): flags are
 * booleans, max_employees an integer ≥ 0 or null (unlimited). The code is
 * fixed once created; activation has its own endpoints.
 */
class SubscriptionPlanRequest extends FormRequest
{
    public const MAX_PRICE = 1_000_000_000;

    public const MAX_TRIAL_DAYS = 365;

    public const MAX_EMPLOYEES = 100_000;

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $required = $creating ? 'required' : 'sometimes';

        $rules = [
            'code' => $creating
                ? ['required', 'string', 'regex:/^[A-Z][A-Z0-9_]{1,31}$/', Rule::unique('subscription_plans', 'code')]
                : ['prohibited'],
            'name' => [$required, 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price' => [$required, 'integer', 'min:0', 'max:'.self::MAX_PRICE],
            'billing_interval' => [$required, 'string', Rule::enum(BillingInterval::class)],
            'trial_days' => [$required, 'integer', 'min:0', 'max:'.self::MAX_TRIAL_DAYS],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'features' => [$required, 'array'],
            'is_active' => ['prohibited'],
            'limits' => ['prohibited'],
            'id' => ['prohibited'],
        ];

        foreach (PlanFeature::cases() as $feature) {
            $rules['features.'.$feature->value] = $feature->isLimit()
                ? ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.self::MAX_EMPLOYEES]
                : ['sometimes', 'boolean:strict'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $features = $this->input('features');
            if (! is_array($features)) {
                return;
            }
            $known = array_map(fn (PlanFeature $f) => $f->value, PlanFeature::cases());
            foreach (array_keys($features) as $key) {
                if (! in_array($key, $known, true)) {
                    $validator->errors()->add('features.'.$key, 'Unknown feature. Allowed: '.implode(', ', $known).'.');
                }
            }
        }];
    }
}
