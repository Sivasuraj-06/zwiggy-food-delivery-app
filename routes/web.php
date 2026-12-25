<?php

use Illuminate\Support\Facades\Route;

// The customer web app is a single Blade shell; Alpine.js (public/js/app.js) renders pages from the JSON API
// and uses hash routes (#/orders), so no other server routes are needed.
Route::view('/', 'app')->name('app');

// Target of the verification email. Outside /api so it is a normal page visit that ends on the app.
Route::get('/verify-email/{id}/{hash}', [\App\Http\Controllers\Api\V1\AuthController::class, 'verifyEmailInBrowser'])
    ->middleware(['signed', 'throttle:auth'])
    ->name('verification.browser');
