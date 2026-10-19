<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Factory-scoped permissions. The string value is the Gate ability name,
 * e.g. Gate::allows('orders.view') or the `can:orders.view` middleware.
 *
 * Resolution (see App\Providers\AuthServiceProvider):
 * - SUPER_ADMIN: platform-wide, allowed everything.
 * - FACTORY_OWNER: every permission, but only inside their own factory.
 * - EMPLOYEE: only permissions granted on their membership, never owner-only ones.
 * - CUSTOMER: none.
 */
enum Permission: string
{
    case FACTORY_VIEW = 'factory.view';
    case FACTORY_MANAGE = 'factory.manage';

    case EMPLOYEES_VIEW = 'employees.view';
    case EMPLOYEES_CREATE = 'employees.create';
    case EMPLOYEES_UPDATE = 'employees.update';
    case EMPLOYEES_DELETE = 'employees.delete';

    case CUSTOMERS_VIEW = 'customers.view';
    case CUSTOMERS_CREATE = 'customers.create';
    case CUSTOMERS_UPDATE = 'customers.update';

    case ORDERS_VIEW = 'orders.view';
    case ORDERS_CREATE = 'orders.create';
    case ORDERS_UPDATE = 'orders.update';
    case ORDERS_MEASURE = 'orders.measure';
    case ORDERS_STATUS_UPDATE = 'orders.status_update';

    case PAYMENTS_VIEW = 'payments.view';
    case PAYMENTS_CREATE = 'payments.create';

    case EXPENSES_VIEW = 'expenses.view';
    case EXPENSES_CREATE = 'expenses.create';
    case EXPENSES_UPDATE = 'expenses.update';
    case EXPENSES_DELETE = 'expenses.delete';

    case PRICING_VIEW = 'pricing.view';
    case PRICING_MANAGE = 'pricing.manage';

    case SERVICES_VIEW = 'services.view';
    case SERVICES_MANAGE = 'services.manage';

    case REPORTS_VIEW = 'reports.view';
    case ANALYTICS_VIEW = 'analytics.view';

    case PROMOTIONS_VIEW = 'promotions.view';
    case PROMOTIONS_MANAGE = 'promotions.manage';

    case SUBSCRIPTION_VIEW = 'subscription.view';
    case SUBSCRIPTION_MANAGE = 'subscription.manage';

    case SETTINGS_VIEW = 'settings.view';
    case SETTINGS_MANAGE = 'settings.manage';

    case AUDIT_LOG_VIEW = 'audit_log.view';

    public function group(): string
    {
        return Str::before($this->value, '.');
    }

    public function label(): string
    {
        return Str::of($this->name)->lower()->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * Employee management stays with the factory owner (master spec §33:
     * "Employee cannot create another employee"). These can never be granted
     * to an employee, whatever their stored grants say.
     */
    public function isOwnerOnly(): bool
    {
        return in_array($this, [self::EMPLOYEES_CREATE, self::EMPLOYEES_UPDATE, self::EMPLOYEES_DELETE], true);
    }

    /**
     * Route abilities that are not a permission of their own: granted by any
     * one of the listed permissions. `services.list`: the services list, to
     * see the catalogue or to add a service to an order, which PERMISSIONS.md
     * grants with orders.update alone (FINAL_SYSTEM_CHECK.md C1).
     *
     * @return array<string, list<self>>
     */
    public static function composites(): array
    {
        return ['services.list' => [self::SERVICES_VIEW, self::ORDERS_UPDATE]];
    }
}
