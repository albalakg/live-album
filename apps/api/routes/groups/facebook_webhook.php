<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FacebookWebhookController;

// Meta Facebook Login Data Deletion Callback (signed_request verified with FACEBOOK_CLIENT_SECRET).
Route::post('/webhooks/facebook/data-deletion', [FacebookWebhookController::class, 'dataDeletion'])
    ->middleware('throttle:60,1');
Route::get('/webhooks/facebook/data-deletion', [FacebookWebhookController::class, 'dataDeletionStatus'])
    ->middleware('throttle:60,1');
