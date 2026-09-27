<?php

declare(strict_types=1);

namespace App\Domain;

use DomainException;

/**
 * A business rule was violated (e.g. invalid status transition, overpayment).
 * API endpoints (Phase 4+) map it to 422 with this message.
 */
final class DomainRuleViolation extends DomainException {}
