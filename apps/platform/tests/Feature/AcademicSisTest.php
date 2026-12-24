<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $context */
function academicSisEnrollmentSequence(array $context, string $code, string $prefix): string
{
    activateTestTenantContext($context);

    $id = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $id,
        'tenant_id' => $context['tenant_id'],
        'sequence_key_hash' => hash('sha256', "{$context['tenant_id']}|direct|{$code}"),
        'sequence_code' => $code,
        'scope_type' => 'tenant',
        'scope_id' => $context['tenant_id'],
        'reset_policy' => 'never',
        'format_pattern' => "{$prefix}-{period}-{number}",
        'next_value' => 1,
        'padding_width' => 5,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('creates an academic session in the active campus context', function (): void {
    $context = academicSisContext();

    $response = $this->postJson('/api/v1/academics/sessions', [
        'code' => '2026-27',
        'name' => 'Academic Year 2026–27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
    ], $context['headers'])
        ->assertCreated()
        ->assertJsonPath('data.attributes.code', '2026-27')
        ->assertJsonPath('data.attributes.is_current', true);

    activateTestTenantContext($context);
    $this->assertDatabaseHas('audit_events', [
        'tenant_id' => $context['tenant_id'],
        'action' => 'academics.session.created',
        'aggregate_id' => $response->json('data.id'),
    ]);
});

it('enrolls, promotes and transitions a student idempotently without erasing history', function (): void {
    $context = academicSisContext();
    $sessionHeaders = $context['headers'];

    $current = $this->postJson('/api/v1/academics/sessions', [
        'code' => '2026-27',
        'name' => 'Academic Year 2026–27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
    ], $context['headers'])->assertCreated();
    $sessionHeaders['X-Academic-Session-ID'] = $current->json('data.id');

    $payload = [
        'student_number_sequence_id' => academicSisEnrollmentSequence($context, 'STUDENT', 'STU'),
        'household_number_sequence_id' => academicSisEnrollmentSequence($context, 'HOUSEHOLD', 'HH'),
        'period_key' => '2026-27',
        'given_name' => 'Areeba',
        'family_name' => 'Zahid',
        'date_of_birth' => '2014-04-18',
        'admitted_on' => '2026-08-01',
        'household_name' => 'Zahid Family',
        'guardian_given_name' => 'Muhammad',
        'guardian_family_name' => 'Zahid',
        'guardian_email' => 'guardian@example.test',
        'guardian_phone' => '+92 300 1234567',
        'guardian_relationship' => 'father',
        'academic_section_id' => $context['section_id'],
        'roll_number' => '06-A-01',
    ];
    $enrollmentHeaders = [
        ...$sessionHeaders,
        'Idempotency-Key' => 'student-enrollment-2026-0001',
    ];

    $created = $this->postJson('/api/v1/sis/students', $payload, $enrollmentHeaders)
        ->assertCreated()
        ->assertJsonPath('data.attributes.student_number', 'STU-2026-27-00001');
    $studentId = $created->json('data.id');
    $currentEnrollmentId = $created->json('data.attributes.active_enrollment.id');
    $currentEnrollmentVersion = $created->json('data.attributes.active_enrollment.version');

    $this->postJson('/api/v1/sis/students', $payload, $enrollmentHeaders)
        ->assertOk()
        ->assertJsonPath('data.id', $studentId);

    activateTestTenantContext($context);
    $this->assertDatabaseCount('households', 1);
    $this->assertDatabaseCount('guardians', 1);
    $this->assertDatabaseCount('students', 1);
    $this->assertDatabaseCount('enrollments', 1);
    $this->assertDatabaseCount('sis_student_enrollment_receipts', 1);
    $this->assertDatabaseCount('tenant_number_allocations', 2);
    $this->assertDatabaseHas('student_lifecycle_events', [
        'student_id' => $studentId,
        'event_type' => 'admitted',
    ]);

    $next = $this->postJson('/api/v1/academics/sessions', [
        'code' => '2027-28',
        'name' => 'Academic Year 2027–28',
        'starts_on' => '2027-08-01',
        'ends_on' => '2028-06-30',
        'status' => 'planning',
        'is_current' => false,
    ], $context['headers'])->assertCreated();

    $promoted = $this->postJson(
        "/api/v1/sis/students/{$studentId}/promotions",
        [
            'expected_enrollment_id' => $currentEnrollmentId,
            'expected_enrollment_version' => $currentEnrollmentVersion,
            'target_academic_session_id' => $next->json('data.id'),
            'target_academic_section_id' => $context['section_id'],
            'effective_on' => '2027-08-01',
            'roll_number' => '07-A-01',
            'reason' => 'Annual promotion',
        ],
        [
            ...$sessionHeaders,
            'Idempotency-Key' => 'student-promotion-2027-0001',
        ],
    )
        ->assertCreated()
        ->assertJsonPath('data.id', $studentId);

    $currentEnrollmentId = $promoted->json('data.attributes.active_enrollment.id');
    $currentEnrollmentVersion = $promoted->json('data.attributes.active_enrollment.version');

    activateTestTenantContext($context);
    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseHas('student_lifecycle_events', [
        'student_id' => $studentId,
        'event_type' => 'promoted',
    ]);
    $this->assertDatabaseHas('audit_events', [
        'tenant_id' => $context['tenant_id'],
        'action' => 'sis.student.promoted',
        'aggregate_id' => $studentId,
    ]);

    $targetSectionId = (string) Str::uuid7();
    $academicClassId = (string) DB::table('academic_sections')
        ->where('id', $context['section_id'])
        ->value('academic_class_id');
    DB::table('academic_sections')->insert([
        'id' => $targetSectionId,
        'tenant_id' => $context['tenant_id'],
        'campus_id' => $context['campus_id'],
        'academic_class_id' => $academicClassId,
        'code' => 'B',
        'name' => 'Section B',
        'capacity' => 35,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $targetSessionId = $next->json('data.id');
    $lifecycleHeaders = [
        ...$sessionHeaders,
        'Idempotency-Key' => 'student-transfer-2027-0001',
    ];
    $transferPayload = [
        'expected_enrollment_id' => $currentEnrollmentId,
        'expected_enrollment_version' => $currentEnrollmentVersion,
        'target_campus_id' => $context['campus_id'],
        'target_academic_session_id' => $targetSessionId,
        'target_academic_section_id' => $targetSectionId,
        'effective_on' => '2027-09-01',
        'roll_number' => '07-B-02',
        'reason' => 'Approved section transfer',
    ];

    $transferred = $this->postJson(
        "/api/v1/sis/students/{$studentId}/transfers",
        $transferPayload,
        $lifecycleHeaders,
    )
        ->assertCreated()
        ->assertJsonPath('data.attributes.status', 'active');
    $this->postJson(
        "/api/v1/sis/students/{$studentId}/transfers",
        $transferPayload,
        $lifecycleHeaders,
    )->assertOk();

    $currentEnrollmentId = $transferred->json('data.attributes.active_enrollment.id');
    $currentEnrollmentVersion = $transferred->json('data.attributes.active_enrollment.version');

    $this->postJson(
        "/api/v1/sis/students/{$studentId}/withdrawals",
        [
            'expected_enrollment_id' => $currentEnrollmentId,
            'expected_enrollment_version' => $currentEnrollmentVersion,
            'effective_on' => '2027-10-01',
            'reason' => 'Family relocation',
        ],
        [
            ...$sessionHeaders,
            'Idempotency-Key' => 'student-withdrawal-2027-0001',
        ],
    )
        ->assertCreated()
        ->assertJsonPath('data.attributes.status', 'withdrawn')
        ->assertJsonPath('data.attributes.active_enrollment', null);

    activateTestTenantContext($context);
    $withdrawnEnrollment = DB::table('enrollments')
        ->where('student_id', $studentId)
        ->where('status', 'withdrawn')
        ->firstOrFail();

    $this->postJson(
        "/api/v1/sis/students/{$studentId}/readmissions",
        [
            'expected_enrollment_id' => $withdrawnEnrollment->id,
            'expected_enrollment_version' => $withdrawnEnrollment->version,
            'target_campus_id' => $context['campus_id'],
            'target_academic_session_id' => $targetSessionId,
            'target_academic_section_id' => $targetSectionId,
            'effective_on' => '2027-11-01',
            'roll_number' => '07-B-03',
            'reason' => 'Approved return',
        ],
        [
            ...$sessionHeaders,
            'Idempotency-Key' => 'student-readmission-2027-0001',
        ],
    )
        ->assertCreated()
        ->assertJsonPath('data.attributes.status', 'active');

    activateTestTenantContext($context);
    $readmittedEnrollment = DB::table('enrollments')
        ->where('student_id', $studentId)
        ->where('status', 'active')
        ->firstOrFail();

    $this->postJson(
        "/api/v1/sis/students/{$studentId}/graduations",
        [
            'expected_enrollment_id' => $readmittedEnrollment->id,
            'expected_enrollment_version' => $readmittedEnrollment->version,
            'effective_on' => '2028-06-30',
            'reason' => 'Program requirements completed',
        ],
        [
            ...$sessionHeaders,
            'Idempotency-Key' => 'student-graduation-2028-0001',
        ],
    )
        ->assertCreated()
        ->assertJsonPath('data.attributes.status', 'graduated')
        ->assertJsonPath('data.attributes.active_enrollment', null);

    activateTestTenantContext($context);
    $this->assertDatabaseCount('enrollments', 4);
    $this->assertDatabaseCount('sis_student_lifecycle_operation_receipts', 5);
    foreach (['transferred', 'withdrawn', 'readmitted', 'graduated'] as $eventType) {
        $this->assertDatabaseHas('student_lifecycle_events', [
            'student_id' => $studentId,
            'event_type' => $eventType,
        ]);
    }
});
