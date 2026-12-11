<?php

use App\Http\Controllers\Api\V1\Reporting\StudentReportConfigurationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/reporting')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('student-report-configuration', [StudentReportConfigurationController::class, 'index'])
            ->name('api.v1.reporting.student-report-configuration.index');
        Route::post('student-report-configuration', [StudentReportConfigurationController::class, 'store'])
            ->name('api.v1.reporting.student-report-configuration.store');
        Route::post('student-report-configuration/validate', [StudentReportConfigurationController::class, 'validateConfiguration'])
            ->name('api.v1.reporting.student-report-configuration.validate');
    });
