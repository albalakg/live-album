<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;

Route::post('login', [AuthController::class, 'login']);
Route::post('signup', [AuthController::class, 'signup']);
Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('reset-password', [AuthController::class, 'resetPassword']);
Route::post('email-confirmation', [AuthController::class, 'confirmEmail']);
Route::get('google/redirect', [AuthController::class, 'googleRedirect']);
Route::get('google/callback', [AuthController::class, 'googleCallback']);
Route::post('google/callback', [AuthController::class, 'googleExchange'])
    ->middleware('throttle:google-auth-code');
Route::get('facebook/redirect', [AuthController::class, 'facebookRedirect']);
Route::get('facebook/callback', [AuthController::class, 'facebookCallback']);
Route::post('facebook/callback', [AuthController::class, 'facebookExchange'])
    ->middleware('throttle:facebook-auth-code');
Route::post('facebook/complete-email', [AuthController::class, 'facebookCompleteEmail'])
    ->middleware('throttle:facebook-auth-code');
Route::post('facebook/verify-email', [AuthController::class, 'facebookVerifyEmail'])
    ->middleware('throttle:facebook-auth-code');
