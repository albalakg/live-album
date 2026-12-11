<?php

use App\Http\Controllers\VendorApplicationController;
use App\Http\Controllers\VendorClaimRequestController;
use Illuminate\Support\Facades\Route;

/* "Join as a vendor" (prefix /api/vendors). Requests land as pending; only an admin can publish a vendor. */
Route::group(['middleware' => 'auth:api'], function () {
    Route::get('applications', [VendorApplicationController::class, 'index']);
    Route::post('applications', [VendorApplicationController::class, 'store'])->middleware('throttle:5,60');
    Route::patch('applications/{id}', [VendorApplicationController::class, 'update'])->whereNumber('id')->middleware('throttle:20,60');
});

/* A business owner asks to claim or remove an unverified index listing. No sign-in needed; stored for an admin, nothing is emailed. */
Route::post('{vendor}/claim-request', [VendorClaimRequestController::class, 'store'])
    ->whereNumber('vendor')->middleware('throttle:5,1');
