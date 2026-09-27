<?php

declare(strict_types=1);

namespace App\Enums;

/** main = the cleaning itself; additional = add-on; delivery = pickup/delivery logistics. */
enum ServiceKind: string
{
    case MAIN = 'main';
    case ADDITIONAL = 'additional';
    case DELIVERY = 'delivery';
}
