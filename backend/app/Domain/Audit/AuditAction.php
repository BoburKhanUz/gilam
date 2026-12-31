<?php

declare(strict_types=1);

namespace App\Domain\Audit;

enum AuditAction: string
{
    case FACTORY_CREATED = 'factory.created';
    case FACTORY_PROFILE_UPDATED = 'factory.profile_updated';
    case FACTORY_SETTINGS_UPDATED = 'factory.settings_updated';
    case FACTORY_WORKING_HOURS_UPDATED = 'factory.working_hours_updated';
    case FACTORY_DISTRICTS_UPDATED = 'factory.districts_updated';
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

    case ORDER_CREATED = 'order.created';
    case ORDER_UPDATED = 'order.updated';
    case ORDER_ITEM_ADDED = 'order.item_added';
    case ORDER_ITEM_UPDATED = 'order.item_updated';
    case ORDER_ITEM_REMOVED = 'order.item_removed';
    case ORDER_MEASUREMENT_RECORDED = 'order.measurement_recorded';
    case ORDER_DISCOUNT_CHANGED = 'order.discount_changed';
    case ORDER_FINAL_PRICED = 'order.final_priced';
    case ORDER_FINAL_CONFIRMED = 'order.final_confirmed';
    case ORDER_STATUS_CHANGED = 'order.status_changed';
    case PAYMENT_RECORDED = 'payment.recorded';
    case PAYMENT_REFUNDED = 'payment.refunded';
    case EXPENSE_CREATED = 'expense.created';
    case EXPENSE_UPDATED = 'expense.updated';
    case EXPENSE_DELETED = 'expense.deleted';
    case EXPENSE_RECEIPT_UPDATED = 'expense.receipt_updated';
    case EXPENSE_RECEIPT_REMOVED = 'expense.receipt_removed';
    case SUBSCRIPTION_ASSIGNED = 'subscription.assigned';
    case SUBSCRIPTION_PLAN_CHANGED = 'subscription.plan_changed';
    case SUBSCRIPTION_RENEWED = 'subscription.renewed';
    case SUBSCRIPTION_CANCELLED = 'subscription.cancelled';
    case SUBSCRIPTION_STATUS_CHANGED = 'subscription.status_changed';
    case SUBSCRIPTION_PAYMENT_RECORDED = 'subscription_payment.recorded';
    case SUBSCRIPTION_PLAN_CREATED = 'subscription_plan.created';
    case SUBSCRIPTION_PLAN_UPDATED = 'subscription_plan.updated';
    case SUBSCRIPTION_PLAN_ACTIVATED = 'subscription_plan.activated';
    case SUBSCRIPTION_PLAN_DEACTIVATED = 'subscription_plan.deactivated';

    case REGION_OPENED = 'region.opened';
    case REGION_CLOSED = 'region.closed';
    case DISTRICT_OPENED = 'district.opened';
    case DISTRICT_CLOSED = 'district.closed';
    case DISTRICT_UPDATED = 'district.updated';

    case CUSTOMER_CREATED = 'customer.created';
    case CUSTOMER_UPDATED = 'customer.updated';
    case CUSTOMER_BLOCKED = 'customer.blocked';
    case CUSTOMER_UNBLOCKED = 'customer.unblocked';
    case CUSTOMER_ACCOUNT_LINKED = 'customer.account_linked';

    // A platform customer's own changes (factory_id null; values not recorded).
    case CUSTOMER_PROFILE_UPDATED = 'customer.profile_updated';
    case CUSTOMER_AVATAR_UPDATED = 'customer.avatar_updated';
    case CUSTOMER_AVATAR_REMOVED = 'customer.avatar_removed';
    case CUSTOMER_ADDRESS_CREATED = 'customer.address_created';
    case CUSTOMER_ADDRESS_UPDATED = 'customer.address_updated';
    case CUSTOMER_ADDRESS_DELETED = 'customer.address_deleted';
    case CUSTOMER_DEFAULT_ADDRESS_CHANGED = 'customer.default_address_changed';

    // The Super Admin's support and own security actions (Phase 16b; platform scope).
    case ADMIN_CUSTOMER_PASSWORD_RESET = 'admin.customer_password_reset';
    case ADMIN_TWO_FACTOR_ENABLED = 'admin.two_factor_enabled';
    case ADMIN_TWO_FACTOR_DISABLED = 'admin.two_factor_disabled';
    case ADMIN_RECOVERY_CODES_REGENERATED = 'admin.recovery_codes_regenerated';
}
