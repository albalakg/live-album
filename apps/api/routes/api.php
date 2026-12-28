<?php

use IlluminateSupportFacadesRoute;
use AppHttpControllersUserController;
use AppHttpControllersEventController;
use AppHttpControllersContactController;
use AppHttpControllersVenueSearchController;

Route::get('user/profile', [UserController::class, 'profile']);
Route::post('contact', [ContactController::class, 'create']);
Route::get('venues/search', [VenueSearchController::class, 'search'])
    ->middleware(['auth:api', 'throttle:120,1']);
