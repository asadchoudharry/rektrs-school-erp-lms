<?php

use App\Http\Controllers\Web\PlatformMfaSessionController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('platform-status'))
    ->name('platform.status');

Route::get('/school', fn () => Inertia::render('school-workspace'))
    ->name('school.workspace');

Route::middleware(['auth', 'throttle:platform-mfa'])
    ->prefix('platform/mfa-challenge')
    ->group(function (): void {
        Route::get('/', [PlatformMfaSessionController::class, 'create'])
            ->name('platform.mfa.challenge');
        Route::post('/', [PlatformMfaSessionController::class, 'store'])
            ->name('platform.mfa.challenge.store');
    });
