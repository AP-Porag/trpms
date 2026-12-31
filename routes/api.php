<?php

use App\Http\Controllers\Api\IntakeController;
use App\Http\Middleware\VerifyIntakeSecret;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Website intake (server to server, no user session)
|--------------------------------------------------------------------------
| Every URL here starts with /api. The throttle runs first, so wrong
| secrets are limited too.
*/

Route::middleware(['throttle:30,1', VerifyIntakeSecret::class])
    ->prefix('intake')
    ->name('api.intake.')
    ->group(function () {
        Route::post('/subscriber', [IntakeController::class, 'subscriber'])->name('subscriber');
        Route::post('/lead', [IntakeController::class, 'lead'])->name('lead');
        Route::post('/meeting', [IntakeController::class, 'meeting'])->name('meeting');
    });
