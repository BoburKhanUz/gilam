<?php

declare(strict_types=1);

namespace App\Enums;

enum FactoryStatus: string
{
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
}
