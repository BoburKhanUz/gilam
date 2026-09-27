<?php

declare(strict_types=1);

namespace App\Enums;

/** How a factory customer record came to exist. */
enum CustomerSource: string
{
    /** Created by the factory (walk-in / phone customer). */
    case MANUAL = 'manual';
    /** Created when the customer ordered through the app. */
    case APP = 'app';
}
