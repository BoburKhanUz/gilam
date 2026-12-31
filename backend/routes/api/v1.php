<?php

use App\Http\Controllers\Api\V1\Admin\CustomerAccountController;
use App\Http\Controllers\Api\V1\Admin\FactoryController as AdminFactoryController;
use App\Http\Controllers\Api\V1\Admin\FactoryOwnerController;
use App\Http\Controllers\Api\V1\Admin\FactorySubscriptionController;
use App\Http\Controllers\Api\V1\Admin\PermissionController;
use App\Http\Controllers\Api\V1\Admin\PlatformController;
use App\Http\Controllers\Api\V1\Admin\ServiceAreaController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\SmsLoginController;
use App\Http\Controllers\Api\V1\Auth\TelegramLoginController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\Customer\AddressController as CustomerAddressController;
use App\Http\Controllers\Api\V1\Customer\DistrictWaitlistController;
use App\Http\Controllers\Api\V1\Customer\NotificationController as CustomerNotificationController;
use App\Http\Controllers\Api\V1\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Api\V1\Customer\ProfileController as CustomerProfileController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Organization\ActivityController;
use App\Http\Controllers\Api\V1\Organization\AnalyticsController;
use App\Http\Controllers\Api\V1\Organization\AuditLogController;
use App\Http\Controllers\Api\V1\Organization\ContextController;
use App\Http\Controllers\Api\V1\Organization\CustomerController;
use App\Http\Controllers\Api\V1\Organization\DashboardController;
use App\Http\Controllers\Api\V1\Organization\EmployeeAccessController;
use App\Http\Controllers\Api\V1\Organization\EmployeeController;
use App\Http\Controllers\Api\V1\Organization\EmployeePermissionController;
use App\Http\Controllers\Api\V1\Organization\ExpenseController;
use App\Http\Controllers\Api\V1\Organization\ExportController;
use App\Http\Controllers\Api\V1\Organization\OrderCalculationController;
use App\Http\Controllers\Api\V1\Organization\OrderController as OrganizationOrderController;
use App\Http\Controllers\Api\V1\Organization\OrderItemController;
use App\Http\Controllers\Api\V1\Organization\OrderPaymentController;
use App\Http\Controllers\Api\V1\Organization\OrderWorkflowController;
use App\Http\Controllers\Api\V1\Organization\PaymentController as OrganizationPaymentController;
use App\Http\Controllers\Api\V1\Organization\PricingController;
use App\Http\Controllers\Api\V1\Organization\ProfileController;
use App\Http\Controllers\Api\V1\Organization\ServiceController;
use App\Http\Controllers\Api\V1\Organization\ServicePriceController;
use App\Http\Controllers\Api\V1\Organization\SettingsController;
use App\Http\Controllers\Api\V1\Organization\SubscriptionController;
use App\Http\Controllers\Api\V1\Public\EstimateController;
use App\Http\Controllers\Api\V1\Public\FactoryDirectoryController;
use App\Http\Controllers\Api\V1\Public\RegionController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 — every route here must be documented in docs/api/openapi.yaml
| (enforced by tests/Feature/Docs/ApiDocumentationTest).
|
| Surfaces:
|   auth/*          public + any authenticated user
|   factories/*     public factory directory (no login)
|   admin/*         SUPER_ADMIN only
|   organization/*  FACTORY_OWNER / EMPLOYEE, inside their resolved factory;
|                   each route names its permission (can:...), see
|                   docs/architecture/FACTORY_MANAGEMENT.md §3
|   customer/*      CUSTOMER only: their own profile, addresses and orders
|                   (docs/architecture/CUSTOMER_MANAGEMENT.md)
|   notifications/*, devices   the caller's own stored notifications and push
|                   devices (customer, owner, employee — Phase 13)
*/

Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
    Route::post('register', 'register')->middleware('throttle:auth-register')->name('register');
    Route::post('login', 'login')->middleware('throttle:auth-login')->name('login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('logout', 'logout')->name('logout');
        Route::get('me', 'me')->name('me');
        Route::post('change-password', 'changePassword')->middleware('throttle:auth-password')->name('change-password');
    });
});

// Customer sign-in with a code from the Telegram bot
// (docs/architecture/TELEGRAM_LOGIN.md). The webhook is called by Telegram
// and proves itself with a secret header (TelegramWebhookRequest).
Route::prefix('auth/telegram')->name('auth.telegram.')->controller(TelegramLoginController::class)->group(function () {
    Route::middleware('throttle:auth-telegram')->group(function () {
        Route::post('start', 'start')->name('start');
        Route::post('verify', 'verify')->name('verify');
    });
    Route::post('webhook', 'webhook')->name('webhook');
});

// Customer sign-in with a code sent by SMS (docs/architecture/SMS_LOGIN.md).
Route::prefix('auth/sms')->name('auth.sms.')->controller(SmsLoginController::class)->group(function () {
    Route::post('start', 'start')->middleware('throttle:auth-sms-start')->name('start');
    Route::post('verify', 'verify')->middleware('throttle:auth-sms-verify')->name('verify');
});

// Super Admin two-factor authentication (Phase 16b, Q10;
// docs/architecture/PHASE_16B_ACCOUNT_SECURITY.md §2). The challenge is the
// second step of a sign-in, so it needs no token.
Route::post('auth/two-factor/challenge', [TwoFactorController::class, 'challenge'])
    ->middleware('throttle:auth-two-factor')->name('auth.two-factor.challenge');

Route::middleware(['auth:sanctum', 'active', 'role:super_admin'])
    ->prefix('auth/two-factor')->name('auth.two-factor.')->controller(TwoFactorController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('throttle:auth-password')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('confirm', 'confirm')->name('confirm');
            Route::post('recovery-codes', 'recoveryCodes')->name('recovery-codes');
            Route::post('disable', 'disable')->name('disable');
        });
    });

Route::prefix('factories')->name('factories.')->controller(FactoryDirectoryController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('nearby', 'nearby')->name('nearby');
    Route::get('{factory}', 'show')->name('show');
});

// Where the platform works (docs/architecture/SERVICE_AREAS.md).
Route::get('regions', RegionController::class)->name('regions.index');

// Public estimate: computes, stores nothing (docs/architecture/PRICING_ENGINE.md).
Route::post('factories/{factory}/estimate', EstimateController::class)
    ->middleware('throttle:estimates')->name('factories.estimate');

// Stored notifications and push devices of the signed-in customer / owner /
// employee (Phase 13, docs/architecture/PHASE_13_NOTIFICATIONS_INTEGRATIONS.md).
// Always the caller's own; recipients are resolved server-side, never sent in.
// `member`: staff need an active factory membership, like on /organization (Phase 14, D3).
Route::middleware(['auth:sanctum', 'active', 'role:customer,factory_owner,employee', 'member'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
    Route::post('devices', [DeviceController::class, 'store'])->middleware('throttle:devices')->name('devices.store');
    Route::delete('devices', [DeviceController::class, 'destroy'])->middleware('throttle:devices')->name('devices.destroy');
});

Route::middleware(['auth:sanctum', 'active', 'role:super_admin', 'two-factor'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');

    // Platform views (Phase 12; docs/architecture/SUPER_ADMIN_WEB.md §7).
    Route::get('dashboard', [PlatformController::class, 'dashboard'])->name('dashboard');
    Route::get('subscription-payments', [PlatformController::class, 'subscriptionPayments'])->name('subscription-payments.index');
    Route::get('audit-logs', [PlatformController::class, 'auditLogs'])->name('audit-logs.index');

    Route::prefix('factories')->name('factories.')->controller(AdminFactoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{factory}', 'show')->name('show');
        Route::patch('{factory}', 'update')->name('update');
        Route::post('{factory}/suspend', 'suspend')->name('suspend');
        Route::post('{factory}/activate', 'activate')->name('activate');
    });

    // Regions and districts, opened one by one (docs/architecture/SERVICE_AREAS.md §2).
    Route::controller(ServiceAreaController::class)->group(function () {
        Route::get('regions', 'index')->name('regions.index');
        Route::get('regions/{region}', 'show')->name('regions.show');
        Route::patch('regions/{region}', 'updateRegion')->name('regions.update');
        Route::patch('districts/{district}', 'updateDistrict')->name('districts.update');
    });

    // Subscriptions (Phase 11; docs/architecture/SUBSCRIPTION_SAAS.md §10).
    Route::prefix('subscription-plans')->name('subscription-plans.')->controller(SubscriptionPlanController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{plan}', 'show')->name('show');
        Route::patch('{plan}', 'update')->name('update');
        Route::post('{plan}/activate', 'activate')->name('activate');
        Route::post('{plan}/deactivate', 'deactivate')->name('deactivate');
    });

    Route::prefix('factories/{factory}/subscription')->name('factories.subscription.')->controller(FactorySubscriptionController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'assign')->name('assign');
        Route::post('payments', 'recordPayment')->middleware('idempotent')->name('payments.store');
        Route::post('cancel', 'cancel')->name('cancel');
    });

    Route::prefix('factory-owners/{owner}')->name('factory-owners.')->controller(FactoryOwnerController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'update')->name('update');
        Route::post('suspend', 'suspend')->name('suspend');
        Route::post('activate', 'activate')->name('activate');
        Route::post('reset-password', 'resetPassword')->name('reset-password');
    });

    // Customer support (Phase 16b, Q13): an exact phone or e-mail only — no list or search.
    Route::prefix('customers')->name('customers.')->controller(CustomerAccountController::class)->group(function () {
        Route::get('lookup', 'lookup')->name('lookup');
        Route::post('{customer}/reset-password', 'resetPassword')->name('reset-password');
    });
});

// `writable`: a read-only subscription (expired / cancelled / none) refuses
// every state-changing request; reading keeps working (SUBSCRIPTION_SAAS.md §9).
Route::middleware(['auth:sanctum', 'active', 'role:factory_owner,employee', 'tenant', 'writable'])
    ->prefix('organization')->name('organization.')->group(function () {
        Route::get('context', ContextController::class)->name('context');
        Route::get('subscription', SubscriptionController::class)->middleware('can:subscription.view')->name('subscription.show');

        Route::get('profile', [ProfileController::class, 'show'])->middleware('can:factory.view')->name('profile.show');
        Route::patch('profile', [ProfileController::class, 'update'])->middleware('can:factory.manage')->name('profile.update');
        Route::post('profile/logo', [ProfileController::class, 'logo'])->middleware(['can:factory.manage', 'throttle:organization-uploads'])->name('profile.logo');

        Route::controller(SettingsController::class)->prefix('settings')->name('settings.')->group(function () {
            Route::get('/', 'show')->middleware('can:settings.view')->name('show');
            Route::patch('/', 'update')->middleware('can:settings.manage')->name('update');
            Route::get('working-hours', 'workingHours')->middleware('can:settings.view')->name('working-hours.show');
            Route::put('working-hours', 'replaceWorkingHours')->middleware('can:settings.manage')->name('working-hours.update');
            Route::get('districts', 'districts')->middleware('can:settings.view')->name('districts.show');
            Route::put('districts', 'replaceDistricts')->middleware('can:settings.manage')->name('districts.update');
        });

        // Employee management is owner-only: employees.create/update/delete never take effect for employees.
        Route::get('permissions', [EmployeePermissionController::class, 'catalog'])->middleware('can:employees.view')->name('permissions.index');

        Route::prefix('employees')->name('employees.')->group(function () {
            Route::get('/', [EmployeeController::class, 'index'])->middleware('can:employees.view')->name('index');
            Route::post('/', [EmployeeController::class, 'store'])->middleware('can:employees.create')->name('store');
            Route::get('{employee}', [EmployeeController::class, 'show'])->middleware('can:employees.view')->name('show');
            Route::patch('{employee}', [EmployeeController::class, 'update'])->middleware('can:employees.update')->name('update');
            Route::delete('{employee}', [EmployeeController::class, 'destroy'])->middleware('can:employees.delete')->name('destroy');

            Route::controller(EmployeeAccessController::class)->middleware('can:employees.update')->group(function () {
                Route::post('{employee}/activate', 'activate')->name('activate');
                Route::post('{employee}/deactivate', 'deactivate')->name('deactivate');
                Route::post('{employee}/suspend', 'suspend')->name('suspend');
                Route::post('{employee}/revoke-access', 'revokeAccess')->name('revoke-access');
                Route::post('{employee}/reset-password', 'resetPassword')->name('reset-password');
            });

            Route::get('{employee}/permissions', [EmployeePermissionController::class, 'show'])->middleware('can:employees.view')->name('permissions.show');
            Route::put('{employee}/permissions', [EmployeePermissionController::class, 'update'])->middleware('can:employees.update')->name('permissions.update');
        });

        Route::prefix('services')->name('services.')->group(function () {
            Route::controller(ServiceController::class)->group(function () {
                // services.view, or orders.update to add one to an order (the active ones only).
                Route::get('/', 'index')->middleware('can:services.list')->name('index');
                Route::post('/', 'store')->middleware('can:services.manage')->name('store');
                Route::put('order', 'reorder')->middleware('can:services.manage')->name('reorder');
                Route::get('{service}', 'show')->middleware('can:services.view')->name('show');
                Route::patch('{service}', 'update')->middleware('can:services.manage')->name('update');
                Route::post('{service}/activate', 'activate')->middleware('can:services.manage')->name('activate');
                Route::post('{service}/deactivate', 'deactivate')->middleware('can:services.manage')->name('deactivate');
            });

            Route::get('{service}/prices', [ServicePriceController::class, 'index'])->middleware('can:pricing.view')->name('prices.index');
            Route::post('{service}/prices', [ServicePriceController::class, 'store'])->middleware('can:pricing.manage')->name('prices.store');
        });

        Route::prefix('customers')->name('customers.')->controller(CustomerController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:customers.view')->name('index');
            Route::post('/', 'store')->middleware('can:customers.create')->name('store');
            Route::get('{customer}', 'show')->middleware('can:customers.view')->name('show');
            Route::patch('{customer}', 'update')->middleware('can:customers.update')->name('update');
            Route::get('{customer}/statistics', 'statistics')->middleware('can:customers.view')->name('statistics');
            Route::post('{customer}/block', 'block')->middleware('can:customers.update')->name('block');
            Route::post('{customer}/unblock', 'unblock')->middleware('can:customers.update')->name('unblock');
            Route::get('{customer}/orders', 'orders')->middleware(['can:customers.view', 'can:orders.view'])->name('orders');
            Route::get('{customer}/payments', 'payments')->middleware(['can:customers.view', 'can:payments.view'])->name('payments');
        });

        Route::post('pricing/preview', [PricingController::class, 'preview'])->middleware('can:pricing.view')->name('pricing.preview');

        // Orders (docs/architecture/ORDER_MANAGEMENT.md §4–§5: permission per action).
        Route::prefix('orders')->name('orders.')->group(function () {
            Route::get('/', [OrganizationOrderController::class, 'index'])->middleware('can:orders.view')->name('index');
            Route::post('/', [OrganizationOrderController::class, 'store'])->middleware(['can:orders.create', 'idempotent'])->name('store');
            Route::get('summary', [OrganizationOrderController::class, 'summary'])->middleware('can:orders.view')->name('summary');
            Route::get('{order}', [OrganizationOrderController::class, 'show'])->middleware('can:orders.view')->name('show');
            Route::patch('{order}', [OrganizationOrderController::class, 'update'])->middleware('can:orders.update')->name('update');
            Route::put('{order}/discount', [OrganizationOrderController::class, 'discount'])->middleware(['can:orders.update', 'can:pricing.manage'])->name('discount');

            Route::post('{order}/items', [OrderItemController::class, 'store'])->middleware('can:orders.update')->name('items.store');
            Route::patch('{order}/items/{item}', [OrderItemController::class, 'update'])->middleware('can:orders.update')->name('items.update');
            Route::delete('{order}/items/{item}', [OrderItemController::class, 'destroy'])->middleware('can:orders.update')->name('items.destroy');
            Route::post('{order}/items/{item}/measurement', [OrderItemController::class, 'measure'])->middleware('can:orders.measure')->name('items.measure');
            Route::post('{order}/finalize', [OrderWorkflowController::class, 'finalize'])->middleware('can:orders.measure')->name('finalize');

            Route::controller(OrderWorkflowController::class)->middleware('can:orders.status_update')->group(function () {
                Route::post('{order}/accept', 'accept')->name('accept');
                Route::post('{order}/reject', 'reject')->name('reject');
                Route::post('{order}/cancel', 'cancel')->name('cancel');
                Route::post('{order}/status', 'advance')->name('status');
                Route::post('{order}/confirm-final', 'confirmFinal')->name('confirm-final');
            });

            Route::get('{order}/payments', [OrderPaymentController::class, 'index'])->middleware('can:payments.view')->name('payments.index');
            Route::post('{order}/payments', [OrderPaymentController::class, 'store'])->middleware(['can:payments.create', 'idempotent'])->name('payments.store');
            Route::post('{order}/refunds', [OrderPaymentController::class, 'refund'])->middleware('can:payments.create')->name('refunds.store');
        });

        Route::prefix('orders/{order}/calculation')->name('orders.calculation.')->controller(OrderCalculationController::class)
            ->middleware('can:orders.view')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('preview', 'preview')->name('preview');
            });

        Route::get('payments', [OrganizationPaymentController::class, 'index'])->middleware('can:payments.view')->name('payments.index');
        Route::get('activity', ActivityController::class)->middleware('can:orders.view')->name('activity');
        Route::get('dashboard', DashboardController::class)->middleware('can:reports.view')->name('dashboard');

        Route::prefix('analytics')->name('analytics.')->controller(AnalyticsController::class)->middleware(['can:analytics.view', 'feature:analytics'])->group(function () {
            Route::get('trend', 'trend')->name('trend');
            Route::get('services', 'services')->name('services');
            Route::get('customers', 'customers')->name('customers');
        });

        // Expenses (Phase 10; BUSINESS_RULES §14).
        Route::prefix('expenses')->name('expenses.')->controller(ExpenseController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:expenses.view')->name('index');
            Route::post('/', 'store')->middleware(['can:expenses.create', 'throttle:organization-uploads'])->name('store');
            Route::get('{expense}', 'show')->middleware('can:expenses.view')->name('show');
            Route::put('{expense}', 'update')->middleware('can:expenses.update')->name('update');
            Route::delete('{expense}', 'destroy')->middleware('can:expenses.delete')->name('destroy');
            Route::post('{expense}/receipt', 'uploadReceipt')->middleware(['can:expenses.update', 'throttle:organization-uploads'])->name('receipt.store');
            Route::delete('{expense}/receipt', 'removeReceipt')->middleware('can:expenses.update')->name('receipt.destroy');
        });
        // CSV exports (D6 / D7): the list's permission + the plan's `exports` feature.
        Route::prefix('exports')->name('exports.')->controller(ExportController::class)->middleware(['feature:exports', 'throttle:exports'])->group(function () {
            Route::get('payments', 'payments')->middleware('can:payments.view')->name('payments');
            Route::get('expenses', 'expenses')->middleware('can:expenses.view')->name('expenses');
            Route::get('report', 'report')->middleware('can:reports.view')->name('report');
        });

        Route::get('audit-logs', AuditLogController::class)->middleware('can:audit_log.view')->name('audit-logs.index');
    });

Route::middleware(['auth:sanctum', 'active', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::controller(CustomerProfileController::class)->prefix('profile')->name('profile.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::patch('/', 'update')->name('update');
        Route::post('avatar', 'uploadAvatar')->middleware('throttle:customer-uploads')->name('avatar.store');
        Route::delete('avatar', 'removeAvatar')->name('avatar.destroy');
    });

    Route::controller(CustomerAddressController::class)->prefix('addresses')->name('addresses.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{address}', 'show')->name('show');
        Route::patch('{address}', 'update')->name('update');
        Route::delete('{address}', 'destroy')->name('destroy');
        Route::post('{address}/default', 'makeDefault')->name('default');
    });

    // "Tell me when my district opens" (docs/architecture/SERVICE_AREAS.md §5).
    Route::controller(DistrictWaitlistController::class)->prefix('district-waitlist')->name('district-waitlist.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{district}', 'store')->name('store');
        Route::delete('{district}', 'destroy')->name('destroy');
    });

    Route::get('orders', [CustomerOrderController::class, 'index'])->name('orders.index');
    Route::post('factories/{factory}/orders', [CustomerOrderController::class, 'store'])
        ->middleware(['throttle:customer-orders', 'idempotent'])->name('orders.store');
    Route::get('orders/{order}', [CustomerOrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{order}/cancel', [CustomerOrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{order}/confirm-final', [CustomerOrderController::class, 'confirmFinal'])->name('orders.confirm-final');
    Route::post('orders/{order}/review', [CustomerOrderController::class, 'review'])->name('orders.review');
    Route::get('orders/{order}/calculation', [CustomerOrderController::class, 'calculation'])->name('orders.calculation');
    Route::get('notifications', [CustomerNotificationController::class, 'index'])->name('notifications.index');
});
