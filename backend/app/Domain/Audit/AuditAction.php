<?php

declare(strict_types=1);

namespace App\Domain\Audit;

enum AuditAction: string
{
    case FACTORY_CREATED = 'factory.created';
    case FACTORY_PROFILE_UPDATED = 'factory.profile_updated';
    case FACTORY_SETTINGS_UPDATED = 'factory.settings_updated';
    case FACTORY_WORKING_HOURS_UPDATED = 'factory.working_hours_updated';
    case FACTORY_LOGO_UPDATED = 'factory.logo_updated';
    case FACTORY_SUSPENDED = 'factory.suspended';
    case FACTORY_ACTIVATED = 'factory.activated';

    case OWNER_CREATED = 'owner.created';
    case OWNER_UPDATED = 'owner.updated';
    case OWNER_SUSPENDED = 'owner.suspended';
    case OWNER_ACTIVATED = 'owner.activated';
    case OWNER_PASSWORD_RESET = 'owner.password_reset';

    case EMPLOYEE_CREATED = 'employee.created';
    case EMPLOYEE_UPDATED = 'employee.updated';
    case EMPLOYEE_ACTIVATED = 'employee.activated';
    case EMPLOYEE_DEACTIVATED = 'employee.deactivated';
    case EMPLOYEE_SUSPENDED = 'employee.suspended';
    case EMPLOYEE_DELETED = 'employee.deleted';
    case EMPLOYEE_PASSWORD_RESET = 'employee.password_reset';
    case EMPLOYEE_ACCESS_REVOKED = 'employee.access_revoked';
    case EMPLOYEE_PERMISSIONS_CHANGED = 'employee.permissions_changed';

    case SERVICE_CREATED = 'service.created';
    case SERVICE_UPDATED = 'service.updated';
    case SERVICE_ACTIVATED = 'service.activated';
    case SERVICE_DEACTIVATED = 'service.deactivated';
    case SERVICES_REORDERED = 'services.reordered';
    case SERVICE_PRICE_CHANGED = 'service.price_changed';

    case CUSTOMER_CREATED = 'customer.created';
    case CUSTOMER_UPDATED = 'customer.updated';
}
