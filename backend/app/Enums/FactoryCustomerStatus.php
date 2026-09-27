<?php

declare(strict_types=1);

namespace App\Enums;

/** A factory's relationship with one customer (docs/architecture/CUSTOMER_MANAGEMENT.md §3). */
enum FactoryCustomerStatus: string
{
    case ACTIVE = 'active';
    /** No new orders with this factory; history stays visible. */
    case BLOCKED = 'blocked';
}
