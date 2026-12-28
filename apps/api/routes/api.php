<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\VenueSearchController;

Route::get('user/profile', [UserController::class, 'profile']);
Route::post('contact', [ContactController::class, 'create']);
Route::get('venues/search', [VenueSearchController::class, 'search'])
    ->middleware(['auth:api', 'throttle:120,1']);
