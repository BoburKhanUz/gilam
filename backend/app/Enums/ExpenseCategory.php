<?php

declare(strict_types=1);

namespace App\Enums;

enum ExpenseCategory: string
{
    case ELECTRICITY = 'electricity';
    case WATER = 'water';
    case GAS = 'gas';
    case RENT = 'rent';
    case SALARY = 'salary';
    case DETERGENT = 'detergent';
    case TRANSPORT = 'transport';
    case EQUIPMENT_REPAIR = 'equipment_repair';
    case ADVERTISING = 'advertising';
    case OTHER = 'other';
}
