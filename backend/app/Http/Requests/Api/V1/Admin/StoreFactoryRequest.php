<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\PaymentMethod;
use App\Http\Requests\Api\V1\Admin\Concerns\SubscriptionPaymentInput;
use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Http\Requests\Api\V1\Concerns\StaffFieldRules;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST admin/factories — a factory and its owner account in one step
 * (the only way a FACTORY_OWNER comes into existence).
 */
class StoreFactoryRequest extends FormRequest
{
    use NormalizesContactInput, SubscriptionPaymentInput;

    protected function phoneFields(): array
    {
        return ['phone', 'secondary_phone', 'owner.phone'];
    }

    protected function emailFields(): array
    {
        return ['email', 'owner.email'];
    }

    public function rules(): array
    {
        return [
            ...FactoryFieldRules::profile(creating: true),
            ...FactoryFieldRules::settings(),
            ...self::prohibit(FactoryFieldRules::PROHIBITED),
            'owner' => ['required', 'array'],
            ...StaffFieldRules::identity(creating: true, prefix: 'owner.'),
            ...StaffFieldRules::password('owner.password'),
            ...self::prohibit(array_map(fn (string $f) => 'owner.'.$f, StaffFieldRules::PROHIBITED)),
            // Decision D1: every new factory starts on a plan the Super Admin picks
            // (its trial, or — for a plan without one — the first payment).
            'subscription_plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')],
            'subscription_payment' => ['sometimes', 'array:amount,method,reference,paid_at,notes', 'required_array_keys:amount,method'],
            ...self::paymentRules('subscription_payment.', required: false),
        ];
    }

    /** @return array<string, mixed> */
    public function factoryData(): array
    {
        return $this->safe()->except(['owner', 'subscription_plan_id', 'subscription_payment']);
    }

    public function plan(): SubscriptionPlan
    {
        return SubscriptionPlan::query()->findOrFail((int) $this->validated('subscription_plan_id'));
    }

    /** @return array{amount: int, method: PaymentMethod, reference: ?string, paid_at: ?CarbonImmutable, notes: ?string}|null */
    public function payment(): ?array
    {
        return self::toPayment($this->validated('subscription_payment'));
    }

    /** @return array<string, mixed> */
    public function ownerData(): array
    {
        return array_intersect_key($this->validated('owner'), array_flip(['first_name', 'last_name', 'phone', 'email', 'password']));
    }
}
