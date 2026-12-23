<?php

use App\Http\Controllers\Web\PlatformMfaSessionController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/school/academic-setup', fn () => Inertia::render('school-initial-academics'))
    ->middleware('throttle:school-signup-status')
    ->name('school.academic-setup');

Route::get('/school-owner/onboarding', fn () => Inertia::render('fresh-school-owner'))
    ->middleware('throttle:platform-mfa')
    ->name('school-owner.onboarding');

Route::get('/platform/applications', fn () => Inertia::render('school-applications-review'))
    ->middleware('throttle:platform-mfa')
    ->name('platform.applications');

Route::get('/school/sports', fn () => Inertia::render('sports'))
    ->middleware('throttle:school-signup-status')
    ->name('school.sports');

Route::get('/school/question-bank', fn () => Inertia::render('question-bank'))
    ->middleware('throttle:school-signup-status')
    ->name('school.question-bank');

Route::get('/school/get-started', fn () => Inertia::render('school-day-one'))
    ->middleware('throttle:school-signup-status')
    ->name('school.day-one');

Route::get('/start-school', fn () => Inertia::render('school-application'))
    ->middleware('throttle:school-signup-status')
    ->name('school.start');

Route::get('/', fn () => Inertia::render('platform-status'))
    ->name('platform.status');

Route::middleware(['auth', 'throttle:platform-mfa'])
    ->prefix('platform/mfa-challenge')
    ->group(function (): void {
        Route::get('/', [PlatformMfaSessionController::class, 'create'])
            ->name('platform.mfa.challenge');
        Route::post('/', [PlatformMfaSessionController::class, 'store'])
            ->name('platform.mfa.challenge.store');
    });
