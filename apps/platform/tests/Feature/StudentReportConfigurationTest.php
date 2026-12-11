<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('registers protected student report configuration routes', function (): void {
    foreach (['index', 'validate', 'store'] as $action) {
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

function fc13ReportingContext(string $label): array
{
    $context = runtimeTenantContext($label);
    $session = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $session,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'code' => 'FC13',
        'name' => 'Synthetic FC13',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [...$context, 'session' => $session, 'headers' => [...$context['headers'], 'X-Academic-Session-ID' => $session]];
}

it('persists only selected configurations with exact replay and tenant isolation', function (): void {
    $a = fc13ReportingContext('fc13-a');
    $url = '/api/v1/reporting/student-report-configuration';
    $input = ['report_type' => 'report_card', 'format' => 'pdf', 'academic_session_id' => $a['session']];
    $this->getJson($url, $a['headers'])->assertOk()->assertJsonCount(0, 'data.configurations');
    $this->postJson($url.'/validate', $input, $a['headers'])->assertOk();
    $id = $this->postJson($url, $input, $a['headers'])->assertCreated()->json('data.id');
    $this->postJson($url, $input, $a['headers'])->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('meta.replayed', true);
    $this->getJson($url, $a['headers'])->assertOk()->assertJsonCount(1, 'data.configurations');
    $this->postJson($url, [...$input, 'format' => 'invalid'], $a['headers'])->assertUnprocessable();
    activateTestTenantContext($a);
    expect(DB::table('student_report_configurations')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'student_report_configuration.created')->count())->toBe(1);
    $b = fc13ReportingContext('fc13-b');
    $this->getJson($url, $b['headers'])->assertOk()->assertJsonCount(0, 'data.configurations');
    $this->postJson($url, $input, $b['headers'])->assertUnprocessable();
    activateTestTenantContext($b);
    DB::table('tenant_memberships')->where('user_id', $b['actor']->getKey())->update(['permissions' => json_encode(['academic_reports.read'], JSON_THROW_ON_ERROR)]);
    $this->getJson($url, $b['headers'])->assertOk();
    $this->postJson($url, [...$input, 'academic_session_id' => $b['session']], $b['headers'])->assertForbidden();
});
