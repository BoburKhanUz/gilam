<?php

declare(strict_types=1);

namespace App\Enums;

/** Derived from factory_customers.user_id — never stored. */
enum CustomerType: string
{
    /** Linked to a platform account (can use the customer app). */
    case REGISTERED = 'registered';
    /** Factory-created, no platform access. */
    case WALK_IN = 'walk_in';
}
