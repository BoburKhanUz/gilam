<?php

declare(strict_types=1);

namespace App\Domain;

use DomainException;

/**
 * A business rule was violated (e.g. invalid status transition, overpayment).
 * API endpoints map it to 422 with this message and, when set, a stable
 * machine-readable `code` clients can localize (Phase 8, G5).
 */
final class DomainRuleViolation extends DomainException
{
    public const CUSTOMER_BLOCKED = 'customer_blocked';

    public const DISTRICT_ALREADY_OPEN = 'district_already_open';

    public const DISTRICT_NOT_OPEN = 'district_not_open';

    public const DISTRICT_NOT_SERVED = 'district_not_served';

    public const DISTRICT_REQUIRED = 'district_required';

    public const FACTORY_NOT_ACCEPTING_ORDERS = 'factory_not_accepting_orders';

    public const ORDER_ALREADY_REVIEWED = 'order_already_reviewed';

    public const PLAN_LIMIT_REACHED = 'plan_limit_reached';

    /** @param  array<string, scalar>  $details  extra machine-readable fields (e.g. a plan limit's allowed / used) */
    public function __construct(string $message, public readonly ?string $rule = null, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
