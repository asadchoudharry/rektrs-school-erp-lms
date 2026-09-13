<?php

use App\Domain\Admissions\Actions\SubmitAdmissionApplication;
use App\Domain\Admissions\Actions\TransitionAdmissionApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @param array{tenant_id:string,institution_id:string} $runtime */
function admissionTransitionSequence(array $runtime): string
{
    $sequenceId = (string) Str::uuid7();

    DB::table('tenant_number_sequences')->insert([
        'id' => $sequenceId,
        'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', 'admission-transition-sequence-'.$runtime['tenant_id']),
        'sequence_code' => 'ADMISSION_APPLICATION',
        'scope_type' => 'institution',
        'scope_id' => $runtime['institution_id'],
        'reset_policy' => 'never',
        'format_pattern' => 'APP-{period}-{number}',
        'next_value' => 1,
        'padding_width' => 5,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $sequenceId;
}

/** @param array{tenant_id:string} $runtime */
function admissionTransitionChecker(array $runtime): User
{
    $checker = User::query()->create([
        'name' => 'Admissions Runtime Checker',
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

it('replays an admission decision exactly and rejects changed decision evidence', function (): void {
    $runtime = runtimeTenantContext('admission-transition-replay');
    $sequenceId = admissionTransitionSequence($runtime);
    $application = app(SubmitAdmissionApplication::class)->handle(
        $runtime['actor'],
        [
            'number_sequence_id' => $sequenceId,
            'period_key' => '2026-27',
            'applicant_name' => 'Runtime Applicant',
            'date_of_birth' => '2014-11-05',
            'guardian_name' => 'Runtime Guardian',
            'guardian_phone' => '+92 300 3333333',
        ],
        'admission-transition-submit-0001',
    )['application'];
    $checker = admissionTransitionChecker($runtime);
    $action = app(TransitionAdmissionApplication::class);

    $review = $action->handle($checker, $application, [
        'status' => 'under_review',
        'reason' => 'Application package complete',
    ]);

    $decision = [
        'status' => 'offered',
        'score_basis_points' => 8700,
        'reason' => 'Admissions criteria met',
        'evidence' => [
            'interview' => 'passed',
            'documents' => 'verified',
        ],
    ];

    $offered = $action->handle($checker, $review, $decision);
    $replayed = $action->handle($checker, $offered, $decision);

    expect($offered->status)->toBe('offered')
        ->and($replayed->status)->toBe('offered')
        ->and((int) $replayed->score_basis_points)->toBe(8700)
        ->and(DB::table('admission_application_events')
            ->where('admission_application_id', $application->getKey())
            ->where('to_status', 'offered')
            ->count())->toBe(1)
        ->and(DB::table('audit_events')
            ->where('action', 'admission.application.transitioned')
            ->where('aggregate_id', $application->getKey())
            ->where('after->status', 'offered')
            ->count())->toBe(1);

    expect(fn () => $action->handle($checker, $replayed, [
        ...$decision,
        'reason' => 'Changed reason on retry',
    ]))->toThrow(
        ValidationException::class,
        'Admission transition replay does not match the original decision evidence or actor.',
    );

    expect(DB::table('admission_application_events')
        ->where('admission_application_id', $application->getKey())
        ->where('to_status', 'offered')
        ->count())->toBe(1);
});

it('preserves maker-checker when the submitter attempts an acceptance decision', function (): void {
    $runtime = runtimeTenantContext('admission-transition-maker-checker');
    $sequenceId = admissionTransitionSequence($runtime);
    $application = app(SubmitAdmissionApplication::class)->handle(
        $runtime['actor'],
        [
            'number_sequence_id' => $sequenceId,
            'period_key' => '2026-27',
            'applicant_name' => 'Maker Checker Applicant',
            'date_of_birth' => '2015-01-20',
            'guardian_name' => 'Maker Checker Guardian',
            'guardian_phone' => '+92 300 4444444',
        ],
        'admission-transition-submit-0002',
    )['application'];
    $checker = admissionTransitionChecker($runtime);
    $action = app(TransitionAdmissionApplication::class);

    $review = $action->handle($checker, $application, ['status' => 'under_review']);
    $offered = $action->handle($checker, $review, [
        'status' => 'offered',
        'score_basis_points' => 9100,
    ]);

    expect(fn () => $action->handle($runtime['actor'], $offered, [
        'status' => 'accepted',
    ]))->toThrow(
        ValidationException::class,
        'Maker-checker control requires a different admissions decision maker.',
    );

    expect($offered->refresh()->status)->toBe('offered')
        ->and(DB::table('admission_application_events')
            ->where('admission_application_id', $application->getKey())
            ->where('to_status', 'accepted')
            ->count())->toBe(0);
});
