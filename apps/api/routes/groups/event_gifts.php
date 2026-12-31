<?php

use App\Http\Controllers\EventGiftController;
use Illuminate\Support\Facades\Route;

Route::group(['middleware' => 'auth:api'], function () {
    Route::get('{event_id}/gifts/settings', [EventGiftController::class, 'showSettings'])->whereNumber('event_id');
    Route::put('{event_id}/gifts/settings', [EventGiftController::class, 'updateSettings'])->whereNumber('event_id');
    Route::post('{event_id}/gifts/onboarding', [EventGiftController::class, 'onboard'])->whereNumber('event_id');
    Route::post('{event_id}/gifts/kyc/refresh', [EventGiftController::class, 'refreshKyc'])->whereNumber('event_id');
    Route::get('{event_id}/gifts/payments', [EventGiftController::class, 'index'])->whereNumber('event_id');
    Route::patch('{event_id}/gifts/payments/{public_id}/thanks', [EventGiftController::class, 'thanks'])
        ->whereNumber('event_id')
        ->where('public_id', '[0-9A-HJKMNP-TV-Z]{26}');
});
