<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('returns the five role-scoped academic operation read models', function (): void {
    $context = runtimeTenantContext('academic-operations-reads');
    $sessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'code' => '2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $headers = [...$context['headers'], 'X-Academic-Session-ID' => $sessionId];

    $this->getJson('/api/v1/academic-operations/overview', $headers)
        ->assertOk()
        ->assertJsonPath('data.type', 'academic_operations_overviews')
        ->assertJsonPath('data.attributes.role_scope', 'institution');

    $this->getJson('/api/v1/academic-operations/attendance', $headers)
        ->assertOk()
        ->assertJsonPath('data.type', 'academic_attendance_views')
        ->assertJsonPath('data.attributes.selected_section_id', $context['section_id'])
        ->assertJsonCount(1, 'data.attributes.sections');

    $this->getJson('/api/v1/academic-operations/timetable', $headers)
        ->assertOk()
        ->assertJsonPath('data.type', 'academic_timetable_views')
        ->assertJsonPath('meta.total', 0);

    $this->getJson('/api/v1/academic-operations/exam-workspace', $headers)
        ->assertOk()
        ->assertJsonPath('data.type', 'academic_exam_views')
        ->assertJsonPath('data.id', $sessionId);

    $this->getJson('/api/v1/academic-operations/report-jobs', $headers)
        ->assertOk()
        ->assertJsonPath('data.type', 'academic_report_views')
        ->assertJsonPath('meta.total', 0);
});
