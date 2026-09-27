<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

/**
 * ?search=&type=registered|walk_in&status=active|blocked&balance=outstanding
 * The Phase 4 values status=registered|walk_in|with_balance remain accepted
 * as aliases (docs/architecture/CUSTOMER_MANAGEMENT.md P4).
 */
class ListCustomersRequest extends ListRequest
{
    public const LEGACY_STATUSES = ['registered', 'walk_in', 'with_balance'];

    protected array $statuses = ['active', 'blocked', ...self::LEGACY_STATUSES];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['sometimes', 'string', 'in:registered,walk_in'],
            'balance' => ['sometimes', 'string', 'in:outstanding'],
        ];
    }

    public function customerType(): ?string
    {
        $status = $this->validated('status');

        return $this->validated('type') ?? (in_array($status, ['registered', 'walk_in'], true) ? $status : null);
    }

    public function customerStatus(): ?string
    {
        $status = $this->validated('status');

        return in_array($status, ['active', 'blocked'], true) ? $status : null;
    }

    public function outstandingOnly(): bool
    {
        return $this->validated('balance') === 'outstanding' || $this->validated('status') === 'with_balance';
    }
}
