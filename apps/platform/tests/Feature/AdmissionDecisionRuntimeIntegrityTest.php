<?php

use App\Domain\Admissions\Actions\TransitionAdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function admissionDecisionChecker(array $runtime): User
{
    $checker = User::query()->create([
        'name' => 'Admissions Decision Checker',
        'email' => 'admissions-checker-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);

    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $checker->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $checker;
}

/** @param array<string, mixed> $runtime */
function admissionDecisionApplication(array $runtime): AdmissionApplication
{
    return AdmissionApplication::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_program_id' => DB::table('academic_programs')->value('id'),
        'academic_class_id' => DB::table('academic_classes')->value('id'),
        'application_number' => 'APP-DECISION-0001',
        'applicant_name' => 'Areeba Zahid',
        'date_of_birth' => '2014-04-12',
        'guardian_name' => 'Zahid Mehmood',
        'guardian_email_encrypted' => 'zahid@example.test',
        'guardian_phone_encrypted' => '+92 300 1234567',
        'source' => 'online',
        'status' => 'under_review',
        'document_checklist' => [],
        'submitted_at' => now()->subDays(3),
        'submitted_by' => $runtime['actor']->getKey(),
    ]);
}

it('allows only the exact admissions decision replay without duplicating transition evidence', function (): void {
    $runtime = runtimeTenantContext('admission-decision-replay');
    $checker = admissionDecisionChecker($runtime);
    $application = admissionDecisionApplication($runtime);
    $action = app(TransitionAdmissionApplication::class);
    $input = [
        'status' => 'offered',
        'score_basis_points' => 9200,
        'reason' => 'Meets admission threshold',
        'evidence' => [
            'interview_panel' => 'panel-a',
            'documents_verified' => true,
        ],
    ];

    $first = $action->handle($checker, $application, $input);
    $replayed = $action->handle($checker, $first, $input);

    expect($first->status)->toBe('offered')
        ->and($replayed->status)->toBe('offered')
        ->and((string) $replayed->decided_by)->toBe((string) $checker->getKey())
        ->and(DB::table('admission_application_events')->where('admission_application_id', $application->getKey())->count())->toBe(1)
        ->and(DB::table('audit_events')
            ->where('action', 'admission.application.transitioned')
            ->where('aggregate_id', $application->getKey())
            ->count())->toBe(1);

    expect(fn () => $action->handle(
        $checker,
        $replayed,
        [...$input, 'reason' => 'Changed retry evidence'],
    ))->toThrow(
        ValidationException::class,
        'Admission transition replay does not match the original decision evidence or actor.',
    );

    expect(DB::table('admission_application_events')->where('admission_application_id', $application->getKey())->count())->toBe(1);
});

it('preserves admissions maker-checker controls before an offer decision', function (): void {
    $runtime = runtimeTenantContext('admission-decision-maker-checker');
    $application = admissionDecisionApplication($runtime);

    expect(fn () => app(TransitionAdmissionApplication::class)->handle(
        $runtime['actor'],
        $application,
        [
            'status' => 'offered',
            'score_basis_points' => 9000,
            'reason' => 'Maker cannot approve own submission',
        ],
    ))->toThrow(
        ValidationException::class,
        'Maker-checker control requires a different admissions decision maker.',
    );

    expect($application->refresh()->status)->toBe('under_review')
        ->and(DB::table('admission_application_events')->where('admission_application_id', $application->getKey())->count())->toBe(0);
});
