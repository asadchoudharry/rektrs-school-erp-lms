<?php

use App\Domain\Wellbeing\GovernedWellbeingOperations;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function wellbeingChecker(array $runtime): User
{
    $checker = User::query()->create([
        'name' => 'Wellbeing Checker',
        'email' => 'wellbeing-checker-'.Str::lower((string) Str::uuid()).'@example.test',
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

it('serializes wellbeing policy staging and binds exact replay to full policy evidence', function (): void {
    $runtime = runtimeTenantContext('wellbeing-policy-runtime');
    $operations = app(GovernedWellbeingOperations::class);
    $input = [
        'policy_key' => 'wellbeing-policy-runtime-0001',
        'version' => 1,
        'clinical_retention_days' => 365,
        'safeguarding_retention_days' => 3650,
        'safeguarding_thresholds_checksum' => hash('sha256', 'thresholds-one'),
        'consent_rules_checksum' => hash('sha256', 'consent-one'),
        'disclosure_rules_checksum' => hash('sha256', 'disclosure-one'),
        'effective_at' => now()->addDay()->toIso8601String(),
    ];

    $first = $operations->stagePolicy($runtime['actor'], $input);
    $replayed = $operations->stagePolicy($runtime['actor'], $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['data']->id)->toBe($first['data']->id)
        ->and(DB::table('wellbeing_policy_versions')->count())->toBe(1)
        ->and(DB::table('wellbeing_audit_receipts')
            ->where('event_code', 'wellbeing.policy.staged')
            ->count())->toBe(1);

    expect(fn () => $operations->stagePolicy(
        $runtime['actor'],
        [...$input, 'clinical_retention_days' => 730],
    ))->toThrow(
        ValidationException::class,
        'Wellbeing-policy replay has conflicting version, retention, requester or evidence.',
    );
});

it('allows exact wellbeing policy approval replay and rejects conflicting approval evidence', function (): void {
    $runtime = runtimeTenantContext('wellbeing-policy-approval-runtime');
    $checker = wellbeingChecker($runtime);
    $operations = app(GovernedWellbeingOperations::class);
    $policyInput = [
        'policy_key' => 'wellbeing-policy-runtime-0002',
        'version' => 1,
        'clinical_retention_days' => 365,
        'safeguarding_retention_days' => 3650,
        'safeguarding_thresholds_checksum' => hash('sha256', 'thresholds-two'),
        'consent_rules_checksum' => hash('sha256', 'consent-two'),
        'disclosure_rules_checksum' => hash('sha256', 'disclosure-two'),
        'effective_at' => now()->addDay()->toIso8601String(),
    ];
    $staged = $operations->stagePolicy($runtime['actor'], $policyInput);
    $approval = [
        'consent_rules_checksum' => $policyInput['consent_rules_checksum'],
        'disclosure_rules_checksum' => $policyInput['disclosure_rules_checksum'],
        'approval_evidence_checksum' => hash('sha256', 'approval-two'),
    ];

    $first = $operations->approvePolicy($checker, $staged['data']->id, $approval);
    $replayed = $operations->approvePolicy($checker, $staged['data']->id, $approval);

    expect($first->status)->toBe('published')
        ->and($replayed->status)->toBe('published')
        ->and(DB::table('wellbeing_audit_receipts')
            ->where('event_code', 'wellbeing.policy.published')
            ->where('aggregate_id', $staged['data']->id)
            ->count())->toBe(1);

    expect(fn () => $operations->approvePolicy(
        $checker,
        $staged['data']->id,
        [...$approval, 'approval_evidence_checksum' => hash('sha256', 'changed-approval')],
    ))->toThrow(
        ValidationException::class,
        'Wellbeing policy approval replay has conflicting approver or evidence.',
    );
});

it('binds clinic encounter replay to learner actor clinical and emergency evidence', function (): void {
    $runtime = runtimeTenantContext('wellbeing-clinic-runtime');
    $operations = app(GovernedWellbeingOperations::class);
    $studentReference = 'student-runtime-0001';

    $operations->recordConsent($runtime['actor'], [
        'student_reference' => $studentReference,
        'guardian_reference' => 'guardian-runtime-0001',
        'purpose_code' => 'school_clinic_care',
        'consent_checksum' => hash('sha256', 'clinic-consent'),
        'status' => 'active',
        'effective_at' => now()->subMinute()->toIso8601String(),
        'expires_at' => now()->addDay()->toIso8601String(),
    ]);

    $input = [
        'encounter_key' => 'clinic-encounter-runtime-0001',
        'campus_id' => $runtime['campus_id'],
        'student_reference' => $studentReference,
        'symptom_codes' => ['HEADACHE', 'DIZZY'],
        'action_code' => 'rest_and_observe',
        'disposition_code' => 'returned_to_class',
        'note_checksum' => hash('sha256', 'clinic-note-one'),
        'guardian_notification_status' => 'not_required',
        'emergency_override' => false,
        'occurred_at' => now()->subMinutes(5)->toIso8601String(),
        'follow_up_due_at' => now()->addDay()->toIso8601String(),
    ];

    $first = $operations->recordClinicEncounter($runtime['actor'], $input);
    $replayed = $operations->recordClinicEncounter($runtime['actor'], $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['data']->id)->toBe($first['data']->id)
        ->and(DB::table('wellbeing_clinic_encounters')->count())->toBe(1)
        ->and(DB::table('wellbeing_audit_receipts')
            ->where('event_code', 'wellbeing.clinic_encounter.recorded')
            ->count())->toBe(1);

    expect(fn () => $operations->recordClinicEncounter(
        $runtime['actor'],
        [...$input, 'action_code' => 'guardian_contact'],
    ))->toThrow(
        ValidationException::class,
        'Clinic-encounter replay has conflicting learner, actor, clinical or emergency evidence.',
    );
});
