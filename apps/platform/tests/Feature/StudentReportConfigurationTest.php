<?php

use Illuminate\Support\Facades\Route;

it('registers protected student report configuration routes', function (): void {
    foreach (['index', 'validate'] as $action) {
        $route = Route::getRoutes()->getByName('api.v1.reporting.student-report-configuration.'.$action);
        expect($route)->not->toBeNull();
        expect($route->gatherMiddleware())->toContain('auth:sanctum', 'tenant.context', 'tenant.access');
    }
});

it('requires authentication for student report configuration', function (): void {
    $this->getJson('/api/v1/reporting/student-report-configuration')->assertUnauthorized();
    $this->postJson('/api/v1/reporting/student-report-configuration/validate', [
        'report_type' => 'report_card',
        'format' => 'pdf',
        'academic_session_id' => '00000000-0000-4000-8000-000000000001',
    ])->assertUnauthorized();
});
