<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use DomainException;

/** The selected driver cannot perform the operation (the manual driver collects nothing online). */
final class UnsupportedPaymentOperation extends DomainException {}
