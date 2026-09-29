<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

enum Audience: string
{
    /** The order's customer (an app account linked to the factory's customer record). */
    case CUSTOMER = 'customer';
    /** The factory owner and its active employees holding orders.view. */
    case FACTORY_STAFF = 'factory_staff';
    /** The factory owner only. */
    case FACTORY_OWNER = 'factory_owner';
}
