<?php

use App\Http\Controllers\VendorApplicationController;
use Illuminate\Support\Facades\Route;

/* "Join as a vendor" (prefix /api/vendors). Requests land as pending; only an admin can publish a vendor. */
Route::group(['middleware' => 'auth:api'], function () {
    Route::get('applications', [VendorApplicationController::class, 'index']);
    Route::post('applications', [VendorApplicationController::class, 'store'])->middleware('throttle:5,60');
    Route::patch('applications/{id}', [VendorApplicationController::class, 'update'])->whereNumber('id')->middleware('throttle:20,60');
});
