<?php

use App\Http\Controllers\EventAssistantController;
use Illuminate\Support\Facades\Route;

// Event AI assistant. Prefix: api/events. Model calls are capped per host (config/ai.php features.event_assistant).
Route::group(['middleware' => ['auth:api', 'throttle:60,1']], function () {
    Route::get('{event_id}/assistant/bootstrap', [EventAssistantController::class, 'bootstrap'])->whereNumber('event_id');
    Route::get('{event_id}/assistant/threads', [EventAssistantController::class, 'threads'])->whereNumber('event_id');
    Route::post('{event_id}/assistant/threads', [EventAssistantController::class, 'createThread'])->whereNumber('event_id');
    Route::get('{event_id}/assistant/threads/{thread_id}', [EventAssistantController::class, 'showThread'])->whereNumber(['event_id', 'thread_id']);
    Route::patch('{event_id}/assistant/threads/{thread_id}', [EventAssistantController::class, 'renameThread'])->whereNumber(['event_id', 'thread_id']);
    Route::delete('{event_id}/assistant/threads/{thread_id}', [EventAssistantController::class, 'deleteThread'])->whereNumber(['event_id', 'thread_id']);
    Route::post('{event_id}/assistant/threads/{thread_id}/messages', [EventAssistantController::class, 'send'])->whereNumber(['event_id', 'thread_id']);
    Route::post('{event_id}/assistant/actions/{action_id}/confirm', [EventAssistantController::class, 'confirm'])->whereNumber('event_id')->where('action_id', '[0-9A-Za-z]{26}');
    Route::post('{event_id}/assistant/actions/{action_id}/reject', [EventAssistantController::class, 'reject'])->whereNumber('event_id')->where('action_id', '[0-9A-Za-z]{26}');
    Route::post('{event_id}/assistant/insights/{key}/dismiss', [EventAssistantController::class, 'dismissInsight'])->whereNumber('event_id')->where('key', '[a-z_]{2,40}');
});
