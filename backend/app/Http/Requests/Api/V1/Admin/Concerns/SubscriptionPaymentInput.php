<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin\Concerns;

use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * A manual subscription payment (money that already arrived; decision D3 —
 * no gateway). Amount in whole soʻm; paid_at defaults to now and cannot be
 * in the future.
 */
trait SubscriptionPaymentInput
{
    public const MAX_AMOUNT = 1_000_000_000;

    /** @return array<string, list<mixed>> */
    protected static function paymentRules(string $prefix = '', bool $required = true): array
    {
        // Nested: the parent's required_array_keys makes amount / method required.
        $req = $required ? 'required' : 'sometimes';

        return [
            $prefix.'amount' => [$req, 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            $prefix.'method' => [$req, 'string', Rule::enum(PaymentMethod::class)],
            $prefix.'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            $prefix.'paid_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'],
            $prefix.'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $input
     * @return array{amount: int, method: PaymentMethod, reference: ?string, paid_at: ?CarbonImmutable, notes: ?string}|null
     */
    protected static function toPayment(?array $input): ?array
    {
        if ($input === null) {
            return null;
        }

        return [
            'amount' => (int) $input['amount'],
            'method' => PaymentMethod::from($input['method']),
            'reference' => isset($input['reference']) ? trim((string) $input['reference']) ?: null : null,
            'paid_at' => isset($input['paid_at']) ? CarbonImmutable::parse($input['paid_at']) : null,
            'notes' => isset($input['notes']) ? trim((string) $input['notes']) ?: null : null,
        ];
    }
}
