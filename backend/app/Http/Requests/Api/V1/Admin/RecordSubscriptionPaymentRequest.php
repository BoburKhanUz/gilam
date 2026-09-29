<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\PaymentMethod;
use App\Http\Requests\Api\V1\Admin\Concerns\SubscriptionPaymentInput;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** POST admin/factories/{factory}/subscription/payments */
class RecordSubscriptionPaymentRequest extends FormRequest
{
    use SubscriptionPaymentInput;

    public function rules(): array
    {
        return [
            ...self::paymentRules(),
            ...array_fill_keys(['factory_id', 'subscription_id', 'recorded_by', 'period_starts_at', 'period_ends_at'], ['prohibited']),
        ];
    }

    /** @return array{amount: int, method: PaymentMethod, reference: ?string, paid_at: ?CarbonImmutable, notes: ?string} */
    public function payment(): array
    {
        return self::toPayment($this->validated());
    }
}
