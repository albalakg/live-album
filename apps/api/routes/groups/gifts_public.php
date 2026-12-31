<?php

use App\Http\Controllers\EventGiftController;
use Illuminate\Support\Facades\Route;

Route::post('gifts/callback', [EventGiftController::class, 'callback'])->middleware('throttle:gift-callback');
Route::get('gifts/payments/{public_id}', [EventGiftController::class, 'publicStatus'])
    ->where('public_id', '[0-9A-HJKMNP-TV-Z]{26}')
    ->middleware('throttle:60,1');
Route::get('gifts/mock/pages/{page_id}', [EventGiftController::class, 'mockPage']);
Route::post('gifts/mock/pages/{page_id}/complete', [EventGiftController::class, 'mockComplete']);
Route::get('gifts/{slug}', [EventGiftController::class, 'publicSettings'])->middleware('throttle:60,1');
Route::post('gifts/{slug}/pay', [EventGiftController::class, 'createPayment'])->middleware('throttle:gift-create');
