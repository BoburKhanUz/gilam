<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\PaymentMethod;
use App\Http\Requests\Api\V1\Admin\Concerns\SubscriptionPaymentInput;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST admin/factories/{factory}/subscription — assign or change the plan,
 * optionally with a first payment (required for a plan without a trial
 * when the factory has no current term; decision D1).
 */
class AssignSubscriptionRequest extends FormRequest
{
    use SubscriptionPaymentInput;

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')],
            'payment' => ['sometimes', 'array:amount,method,reference,paid_at,notes', 'required_array_keys:amount,method'],
            ...self::paymentRules('payment.', required: false),
            ...array_fill_keys(['factory_id', 'status', 'price', 'current_period_ends_at', 'trial_ends_at'], ['prohibited']),
        ];
    }

    public function plan(): SubscriptionPlan
    {
        return SubscriptionPlan::query()->findOrFail((int) $this->validated('plan_id'));
    }

    /** @return array{amount: int, method: PaymentMethod, reference: ?string, paid_at: ?CarbonImmutable, notes: ?string}|null */
    public function payment(): ?array
    {
        return self::toPayment($this->validated('payment'));
    }
}
