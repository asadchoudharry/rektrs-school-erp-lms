<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('allows an institution administrator to configure subjects and a separate read-only member to consume them', function (): void {
    $context = runtimeTenantContext('f2-role-journey');
    $session = f2CreateSession($this, $context);
    $headers = [...$context['headers'], 'X-Academic-Session-ID' => $session];

    $this->getJson('/api/v1/academics/subjects', $headers)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/academics/subject-offerings?academic_session_id='.$session, $headers)->assertOk()->assertJsonCount(0, 'data');

    $subject = f2CreateSubject($this, $context);
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $headers,
    )->assertCreated()->json('data.id');

    $period = [
        'academic_section_id' => $context['section_id'],
        'subject_offering_id' => $offering,
        'weekday' => 2,
        'starts_at' => '09:00',
        'ends_at' => '10:00',
    ];
    $this->postJson('/api/v1/academic-operations/timetable-entries', $period, [
        ...$headers,
        'Idempotency-Key' => 'f2-role-journey-period-001',
    ])->assertCreated();

    $exam = [
        'name' => 'Term One',
        'code' => 'F2-ROLE',
        'exam_type' => 'term',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'assessments' => [[
            'academic_section_id' => $context['section_id'],
            'subject_offering_id' => $offering,
            'title' => 'Mathematics',
            'maximum_marks' => '75',
            'pass_marks' => '30',
        ]],
    ];
    $this->postJson('/api/v1/academic-operations/exams', $exam, $headers)->assertCreated();

    activateTestTenantContext($context);
    $reader = User::query()->create([
        'name' => 'Synthetic academic reader',
        'email' => 'f2-role-reader@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $context['tenant_id'],
        'user_id' => $reader->getKey(),
        'role_key' => 'academic_reader',
        'permissions' => json_encode(['academics.structure.read', 'timetable.entries.read', 'exams.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Sanctum::actingAs($reader, ["tenant:{$context['tenant_id']}", 'tenant:access']);

    $this->getJson('/api/v1/academics/subjects', $headers)
        ->assertOk()->assertJsonPath('data.0.id', $subject);
    $this->getJson('/api/v1/academics/subject-offerings?academic_session_id='.$session, $headers)
        ->assertOk()->assertJsonPath('data.0.id', $offering);
    $this->getJson('/api/v1/academic-operations/timetable', $headers)
        ->assertOk()->assertJsonPath('data.attributes.entries.0.subject_offering_id', $offering)
        ->assertJsonPath('data.attributes.capabilities.manage_timetable', false);
    $this->getJson('/api/v1/academic-operations/exam-workspace', $headers)
        ->assertOk()->assertJsonPath('data.attributes.assessments.0.subject_offering_id', $offering)
        ->assertJsonPath('data.attributes.capabilities.create_exam', false);

    $this->postJson('/api/v1/academics/subjects', f2SubjectPayload('DENIED'), $headers)->assertForbidden();
    $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($context, $session, $subject), $headers)->assertForbidden();
    $this->patchJson("/api/v1/academics/subject-offerings/{$offering}", ['credits' => 9], $headers)->assertForbidden();
    $this->deleteJson("/api/v1/academics/subject-offerings/{$offering}", [], $headers)->assertForbidden();
    $this->postJson('/api/v1/academic-operations/timetable-entries', $period, [
        ...$headers,
        'Idempotency-Key' => 'f2-role-journey-denied-001',
    ])->assertForbidden();
    $this->postJson('/api/v1/academic-operations/exams', $exam, $headers)->assertForbidden();

    activateTestTenantContext($context);
    expect(DB::table('subjects')->count())->toBe(1)
        ->and(DB::table('subject_offerings')->count())->toBe(1)
        ->and(DB::table('timetable_entries')->count())->toBe(1)
        ->and(DB::table('exam_assessments')->count())->toBe(1);
});
