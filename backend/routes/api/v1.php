<?php

use App\Http\Controllers\Api\V1\Admin\PermissionController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Organization\ContextController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 — every route here must be documented in docs/api/openapi.yaml
| (enforced by tests/Feature/Docs/ApiDocumentationTest).
|
| Surfaces:
|   auth/*          public + any authenticated user
|   admin/*         SUPER_ADMIN only
|   organization/*  FACTORY_OWNER / EMPLOYEE, inside their resolved factory
|   customer/*      CUSTOMER (from Phase 7)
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

Route::middleware(['auth:sanctum', 'active', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
});

Route::middleware(['auth:sanctum', 'active', 'role:factory_owner,employee', 'tenant'])
    ->prefix('organization')->name('organization.')->group(function () {
        Route::get('context', ContextController::class)->name('context');
    });
