<?php

use App\Http\Controllers\EventVendorController;
use Illuminate\Support\Facades\Route;

/* Vendor marketplace inside a signed-in event (prefix /api/events). Access: event owner or admin (assertEventAccess). */
Route::group(['middleware' => 'auth:api'], function () {
    Route::get('{event_id}/vendors/meta', [EventVendorController::class, 'meta'])->whereNumber('event_id');
    Route::put('{event_id}/vendors/prefs', [EventVendorController::class, 'updatePrefs'])->whereNumber('event_id');
    Route::get('{event_id}/vendors/recommendations', [EventVendorController::class, 'recommendations'])->whereNumber('event_id');
    Route::get('{event_id}/vendors/catalog', [EventVendorController::class, 'catalogIndex'])->whereNumber('event_id');
    Route::post('{event_id}/vendors/search/ai', [EventVendorController::class, 'aiSearch'])
        ->whereNumber('event_id')->middleware('throttle:20,1');
    Route::get('{event_id}/vendors/catalog/{vendor_id}', [EventVendorController::class, 'show'])
        ->whereNumber('event_id')->whereNumber('vendor_id');
    Route::get('{event_id}/vendors/catalog/{vendor_id}/explain', [EventVendorController::class, 'explain'])
        ->whereNumber('event_id')->whereNumber('vendor_id')->middleware('throttle:30,1');
    Route::post('{event_id}/vendors/catalog/{vendor_id}/inquiries', [EventVendorController::class, 'inquire'])
        ->whereNumber('event_id')->whereNumber('vendor_id')->middleware('throttle:20,10');

    Route::get('{event_id}/vendors/mine', [EventVendorController::class, 'mineIndex'])->whereNumber('event_id');
    Route::post('{event_id}/vendors/mine', [EventVendorController::class, 'mineStore'])->whereNumber('event_id');
    Route::post('{event_id}/vendors/mine/custom', [EventVendorController::class, 'mineCustomStore'])->whereNumber('event_id');
    Route::patch('{event_id}/vendors/mine/{id}', [EventVendorController::class, 'mineUpdate'])
        ->whereNumber('event_id')->whereNumber('id');
    Route::delete('{event_id}/vendors/mine/{id}', [EventVendorController::class, 'mineDestroy'])
        ->whereNumber('event_id')->whereNumber('id');
    Route::post('{event_id}/vendors/mine/{id}/budget', [EventVendorController::class, 'mineBudget'])
        ->whereNumber('event_id')->whereNumber('id');
    Route::get('{event_id}/vendors/mine/{id}/tasks', [EventVendorController::class, 'mineTasks'])
        ->whereNumber('event_id')->whereNumber('id');
    Route::post('{event_id}/vendors/mine/{id}/link-tasks', [EventVendorController::class, 'mineLinkTasks'])
        ->whereNumber('event_id')->whereNumber('id');
    Route::get('{event_id}/vendors/mine/{id}/task-suggestions', [EventVendorController::class, 'mineTaskSuggestions'])
        ->whereNumber('event_id')->whereNumber('id');
    Route::post('{event_id}/vendors/mine/{id}/task-suggestions', [EventVendorController::class, 'mineApplyTaskSuggestions'])
        ->whereNumber('event_id')->whereNumber('id');
});
