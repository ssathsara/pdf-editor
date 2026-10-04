<?php

use App\Http\Controllers\Api\V1\Sharing\PublicLinkController;
use Illuminate\Support\Facades\Route;

/*
| The SPA owns /app/* and the public share page /s/{token}. Everything under
| them renders the same shell; React Router handles the route and the API
| enforces authorization.
*/
Route::view('/app/{any?}', 'app')->where('any', '.*')->name('app');
Route::view('/s/{token}', 'app')->where('token', '[A-Za-z0-9_-]{20,100}')->name('share-link');

/*
| Anonymous share-link API. Registered on the web group so it always has a
| session (password unlocks, per-session access counting) and CSRF checks,
| even when opened directly rather than from the SPA.
*/
Route::prefix('api/v1/public/links/{token}')
    ->where(['token' => '[A-Za-z0-9_-]{20,100}'])
    ->middleware('throttle:public-links')
    ->controller(PublicLinkController::class)
    ->group(function () {
        Route::get('/', 'show');
        Route::post('unlock', 'unlock')->middleware('throttle:link-passwords');
        Route::get('file', 'file');
        Route::post('claim', 'claim')->middleware('auth:web');
    });

Route::redirect('/', '/app');
