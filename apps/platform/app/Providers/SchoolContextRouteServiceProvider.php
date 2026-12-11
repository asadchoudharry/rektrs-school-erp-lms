<?php

namespace App\Providers;

use App\Http\Controllers\Api\V1\Authentication\AccessTokenController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class SchoolContextRouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::prefix('api/v1/auth')
            ->middleware(['api'])
            ->group(function (): void {
                Route::post('school-contexts', [AccessTokenController::class, 'schoolContexts'])
                    ->middleware('throttle:auth-token')
                    ->name('api.v1.auth.school-contexts.index');
            });
    }
}
