<?php

use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminEventController;
use App\Http\Controllers\Admin\AdminSessionController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminVendorClaimController;
use App\Http\Controllers\Admin\AdminVendorController;
use Illuminate\Support\Facades\Route;

/*
| Internal admin app (apps/admin). Prefix /api/admin. Every route: Passport token (auth:api) + role_id = admin (EnsureAdmin)
| + the `admin` rate limiter. Sign-in is the regular POST /api/auth/login; this group never issues tokens.
*/

Route::middleware(['auth:api', 'admin', 'throttle:admin'])->group(function () {
    Route::get('me', [AdminSessionController::class, 'me']);
    Route::get('dashboard', [AdminDashboardController::class, 'show']);

    Route::get('users', [AdminUserController::class, 'index']);
    Route::get('users/{id}', [AdminUserController::class, 'show'])->whereNumber('id');
    Route::patch('users/{id}', [AdminUserController::class, 'update'])->whereNumber('id');
    Route::post('users/{id}/status', [AdminUserController::class, 'status'])->whereNumber('id');
    Route::post('users/{id}/password-reset-link', [AdminUserController::class, 'passwordResetLink'])->whereNumber('id');

    Route::get('events', [AdminEventController::class, 'index']);
    Route::get('events/{id}', [AdminEventController::class, 'show'])->whereNumber('id');
    Route::patch('events/{id}/features', [AdminEventController::class, 'features'])->whereNumber('id');
    Route::post('events/{id}/archive', [AdminEventController::class, 'archive'])->whereNumber('id');
    Route::post('events/{id}/unarchive', [AdminEventController::class, 'unarchive'])->whereNumber('id');

    Route::get('vendors/meta', [AdminVendorController::class, 'meta']);
    Route::get('vendors', [AdminVendorController::class, 'index']);
    Route::post('vendors', [AdminVendorController::class, 'store']);
    Route::get('vendors/{id}', [AdminVendorController::class, 'show'])->whereNumber('id');
    Route::patch('vendors/{id}', [AdminVendorController::class, 'update'])->whereNumber('id');
    Route::post('vendors/{id}/status', [AdminVendorController::class, 'status'])->whereNumber('id');
    Route::delete('vendors/{id}', [AdminVendorController::class, 'destroy'])->whereNumber('id');

    Route::get('vendor-claim-requests', [AdminVendorClaimController::class, 'index']);
    Route::post('vendor-claim-requests/{id}/approve', [AdminVendorClaimController::class, 'approve'])->whereNumber('id');
    Route::post('vendor-claim-requests/{id}/reject', [AdminVendorClaimController::class, 'reject'])->whereNumber('id');

    Route::get('audit-logs', [AdminAuditLogController::class, 'index']);
});
