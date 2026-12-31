<?php

use App\Http\Controllers\EventTaskController;
use Illuminate\Support\Facades\Route;

Route::group(['middleware' => 'auth:api'], function () {
    Route::get('{event_id}/tasks', [EventTaskController::class, 'index'])->whereNumber('event_id');
    Route::post('{event_id}/tasks', [EventTaskController::class, 'store'])->whereNumber('event_id');
    Route::get('{event_id}/tasks/vendor-summary', [EventTaskController::class, 'vendorSummary'])->whereNumber('event_id');
    Route::put('{event_id}/tasks/{task_id}', [EventTaskController::class, 'update'])
        ->whereNumber('event_id')->whereNumber('task_id');
    Route::patch('{event_id}/tasks/{task_id}', [EventTaskController::class, 'update'])
        ->whereNumber('event_id')->whereNumber('task_id');
    Route::delete('{event_id}/tasks/{task_id}', [EventTaskController::class, 'destroy'])
        ->whereNumber('event_id')->whereNumber('task_id');
    Route::post('{event_id}/tasks/{task_id}/status', [EventTaskController::class, 'setStatus'])
        ->whereNumber('event_id')->whereNumber('task_id');
    Route::post('{event_id}/tasks/apply-template', [EventTaskController::class, 'applyTemplate'])
        ->whereNumber('event_id');
    Route::post('{event_id}/tasks/restore', [EventTaskController::class, 'restore'])
        ->whereNumber('event_id');
    Route::post('{event_id}/tasks/ai/suggest', [EventTaskController::class, 'aiSuggest'])
        ->whereNumber('event_id')->middleware('throttle:20,1');
    Route::post('{event_id}/tasks/ai/add', [EventTaskController::class, 'aiAdd'])
        ->whereNumber('event_id')->middleware('throttle:30,1');
});
