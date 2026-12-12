<?php

namespace App\Providers;

use App\Http\Controllers\Api\V1\Accreditation\AccreditationEvidenceController;
use App\Http\Controllers\Api\V1\Accreditation\AccreditationEvidenceSnapshotController;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

final class AccreditationEvidenceRouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([
            'accreditation.evidence.read',
            'accreditation.evidence.submit',
            'accreditation.evidence.review',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }

        Route::prefix('api/v1/accreditation')
            ->middleware(['api', 'auth:sanctum', 'tenant.context', 'tenant.access'])
            ->group(function (): void {
                Route::get('catalog', [AccreditationEvidenceController::class, 'catalog']);
                Route::get('evidence/artifacts', [AccreditationEvidenceController::class, 'artifacts']);
                Route::post('evidence/snapshots', [AccreditationEvidenceSnapshotController::class, 'store']);
                Route::get('evidence', [AccreditationEvidenceController::class, 'index']);
                Route::post('evidence', [AccreditationEvidenceController::class, 'store']);
                Route::post('evidence/{evidence}/review', [AccreditationEvidenceController::class, 'review'])
                    ->whereUuid('evidence');
                Route::post('evidence/{evidence}/resubmissions', [AccreditationEvidenceController::class, 'resubmit'])
                    ->whereUuid('evidence');
                Route::get('evidence/{evidence}/history', [AccreditationEvidenceController::class, 'history'])
                    ->whereUuid('evidence');
            });

        Route::middleware(['web', 'throttle:school-signup-status'])
            ->get('/school/accreditation-evidence', fn () => Inertia::render('accreditation-evidence'))
            ->name('school.accreditation-evidence');
    }
}
