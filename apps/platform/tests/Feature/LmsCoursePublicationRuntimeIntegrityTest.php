<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Learning\Actions\CreateLmsCourse;
use App\Domain\Learning\Actions\PublishLmsCourse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @param array{tenant_id:string} $runtime */
function lmsPublicationRuntimeChecker(array $runtime, string $label): User
{
    $checker = User::query()->create([
        'name' => 'LMS Publication Checker '.$label,
        'email' => 'lms-publisher-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);

    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $checker->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['lms.courses.publish'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $checker;
}

it('replays LMS course publication exactly and rejects publisher parent or graph drift', function (): void {
    $runtime = runtimeTenantContext('lms-course-publish-replay');
    $sessionId = (string) Str::uuid7();

    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => 'LMS-2026-27',
        'name' => 'LMS Academic Session 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $sessionId,
    );

    $course = app(CreateLmsCourse::class)->handle($runtime['actor'], [
        'code' => 'MATH-6-RUNTIME',
        'title' => 'Mathematics Grade 6 Runtime',
        'version' => 1,
        'completion_policy' => ['required_percent' => 100],
        'sections' => [[
            'title' => 'Numbers',
            'items' => [[
                'kind' => 'lesson',
                'title' => 'Whole Numbers',
                'content_reference' => 'object://learning/math-6/whole-numbers',
                'content_checksum' => hash('sha256', 'whole-numbers-v1'),
                'required' => true,
                'metadata' => ['duration_minutes' => 30],
            ]],
        ]],
    ]);
    $checker = lmsPublicationRuntimeChecker($runtime, 'Primary');
    $otherChecker = lmsPublicationRuntimeChecker($runtime, 'Other');
    $action = app(PublishLmsCourse::class);

    $published = $action->handle($checker, $course);
    $replayed = $action->handle($checker, $published);

    expect($published->status)->toBe('published')
        ->and($replayed->status)->toBe('published')
        ->and($replayed->getKey())->toBe($published->getKey())
        ->and((string) $replayed->published_by)->toBe((string) $checker->getKey())
        ->and(DB::table('audit_events')
            ->where('action', 'lms.course.published')
            ->where('aggregate_id', $course->getKey())
            ->count())->toBe(1);

    expect(fn () => $action->handle($otherChecker, $replayed))
        ->toThrow(
            ValidationException::class,
            'Course publication replay does not match the original content evidence or publisher.',
        );

    DB::table('lms_courses')
        ->where('id', $course->getKey())
        ->update(['content_checksum' => hash('sha256', 'tampered-parent-content')]);

    expect(fn () => $action->handle($checker, $replayed->refresh()))
        ->toThrow(
            ValidationException::class,
            'Course publication replay does not match the original content evidence or publisher.',
        );

    DB::table('lms_courses')
        ->where('id', $course->getKey())
        ->update(['content_checksum' => $course->content_checksum]);

    $sectionId = DB::table('lms_course_sections')
        ->where('lms_course_id', $course->getKey())
        ->value('id');
    DB::table('lms_learning_items')
        ->where('lms_course_section_id', $sectionId)
        ->update([
            'title' => 'Whole Numbers Tampered',
            'content_checksum' => hash('sha256', 'whole-numbers-v2'),
        ]);

    expect(fn () => $action->handle($checker, $replayed->refresh()))
        ->toThrow(
            ValidationException::class,
            'Course publication replay does not match the original content evidence or publisher.',
        );

    expect(DB::table('audit_events')
        ->where('action', 'lms.course.published')
        ->where('aggregate_id', $course->getKey())
        ->count())->toBe(1);
});
