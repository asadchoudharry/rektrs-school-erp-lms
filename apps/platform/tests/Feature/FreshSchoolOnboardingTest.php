<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Imports\GovernedImportOperations;
use App\Domain\Onboarding\Actions\ApproveTenantActivation;
use App\Domain\Onboarding\Actions\ClaimFreshSchoolOwner;
use App\Domain\Onboarding\Actions\ConfigureFreshSchoolAcademics;
use App\Domain\Onboarding\Actions\CreateTenantImportPlan;
use App\Domain\Onboarding\Actions\InviteFreshSchoolOwner;
use App\Domain\Onboarding\Actions\RecordTenantOnboardingStep;
use App\Domain\Onboarding\Actions\RequestTenantActivation;
use App\Domain\Onboarding\Actions\VerifyFreshSchoolLaunchReadiness;
use App\Domain\Sis\Actions\ExecuteSisAcademicStructureImport;
use App\Domain\Sis\Actions\ExecuteSisPiiImport;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function freshSchoolFixture(string $label, bool $complete = true): array
{
    $actor = User::query()->create([
        'name' => 'Synthetic Fresh School Operator', 'email' => $label.'@example.test',
        'password' => 'not-used-in-test', 'platform_role' => 'platform_super_admin',
        'status' => 'active', 'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
    Plan::query()->create(['code' => 'fresh-'.$label, 'name' => 'Synthetic SaaS Plan',
        'billing_intervals' => [], 'features' => [], 'limits' => [], 'is_active' => true]);
    $created = app(ProvisionTenant::class)->handle($actor, [
        'legal_name' => 'Synthetic New School', 'slug' => 'fresh-'.$label, 'plan_code' => 'fresh-'.$label,
        'data_region' => 'pk-south', 'currency' => 'PKR', 'locale' => 'en-PK', 'timezone' => 'Asia/Karachi',
        'institution_name' => 'Synthetic New Institution', 'campus_name' => 'Main', 'campus_code' => 'MAIN',
        'owner_email' => 'new-owner@example.test',
    ], 'fresh-school-provision-'.$label);
    $tenantId = $created['tenant']->getKey();
    app(PostgresTenantScope::class)->activate($tenantId);
    $institutionId = DB::table('institutions')->where('tenant_id', $tenantId)->value('id');
    $campusId = DB::table('campuses')->where('tenant_id', $tenantId)->value('id');
    app(TenantContext::class)->initialize(tenantId: $tenantId, institutionId: $institutionId, campusId: $campusId);
    if ($complete) {
        $invitation = app(InviteFreshSchoolOwner::class)->handle($actor, $tenantId, [
            'invitation_key' => 'domain-claim-'.$tenantId,
            'email' => 'new-owner@example.test',
            'expires_at' => now()->addDay()->toIso8601String(),
        ]);
        app(ClaimFreshSchoolOwner::class)->handle($tenantId, [
            'invitation_id' => $invitation['invitation']->getKey(),
            'invitation_token' => $invitation['invitation_token'],
            'email' => 'new-owner@example.test',
            'name' => 'Synthetic Owner',
            'password' => 'Violet!Orbit-5729',
        ]);
        app(ConfigureFreshSchoolAcademics::class)->handle($actor, $tenantId, [
            'session' => ['code' => '2026-27', 'name' => 'Synthetic Academic Year',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30'],
            'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
            'classes' => [
                ['code' => 'G1', 'name' => 'Grade One', 'sections' => [
                    ['code' => 'A', 'name' => 'Section A', 'capacity' => 30],
                ]],
            ],
        ]);
        app(VerifyFreshSchoolLaunchReadiness::class)->handle($actor, $tenantId);
    }

    return compact('actor', 'tenantId', 'institutionId', 'campusId');
}

function freshSchoolRequest(array $f): array
{
    return app(RequestTenantActivation::class)->handle($f['actor'], $f['tenantId'], [
        'request_key' => 'fresh-activation-'.$f['tenantId'], 'readiness_checksum' => hash('sha256', $f['tenantId']),
    ]);
}

it('activates a fresh school without any legacy import plan or learner records', function (): void {
    $f = freshSchoolFixture('activation');
    $request = freshSchoolRequest($f);
    expect(DB::table('tenant_import_plans')->count())->toBe(0)
        ->and(DB::table('tenant_onboarding_steps')->count())->toBe(7);
    $action = app(ApproveTenantActivation::class);
    expect(fn () => $action->handle($f['actor'], $request['request']->id))
        ->toThrow(ValidationException::class);
    $approved = $action->handle($f['actor'], $request['request']->id, null, true);
    expect($approved->status)->toBe('approved')
        ->and(DB::table('tenants')->where('id', $f['tenantId'])->value('status'))->toBe('active')
        ->and(DB::table('institutions')->value('status'))->toBe('active')
        ->and(DB::table('campuses')->value('status'))->toBe('active');
    foreach (['students', 'households', 'guardians', 'student_guardians', 'enrollments', 'legacy_record_links'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
    expect(freshSchoolRequest($f)['replayed'])->toBeTrue();
});

it('requires an MFA-verified sole platform super admin to explicitly confirm a fresh school', function (): void {
    $f = freshSchoolFixture('single-admin-mfa');
    $request = freshSchoolRequest($f);
    $f['actor']->forceFill(['platform_mfa_verified_at' => null])->save();
    expect(fn () => app(ApproveTenantActivation::class)->handle(
        $f['actor'], $request['request']->id, null, true,
    ))->toThrow(AuthorizationException::class);
    expect(DB::table('tenants')->where('id', $f['tenantId'])->value('status'))->toBe('onboarding');
    $f['actor']->forceFill(['platform_mfa_verified_at' => now()])->save();
    $approved = app(ApproveTenantActivation::class)->handle(
        $f['actor'], $request['request']->id, null, true,
    );
    expect($approved->status)->toBe('approved');
    expect(DB::table('tenant_activation_requests')->where('id', $approved->id)
        ->value('approval_evidence_checksum'))->toMatch('/^[a-f0-9]{64}$/');
    expect(DB::table('tenants')->where('id', $f['tenantId'])->value('status'))->toBe('active');
});

it('rejects legacy import plans batches and both SIS migration executors for fresh schools', function (): void {
    $f = freshSchoolFixture('no-import');
    expect(fn () => app(CreateTenantImportPlan::class)->handle($f['actor'], $f['tenantId'], []))
        ->toThrow(ValidationException::class);
    expect(fn () => app(GovernedImportOperations::class)->createBatch($f['actor'], ['source_system' => 'smart_school_7_2']))
        ->toThrow(ValidationException::class);
    $batch = (string) Str::uuid7();
    expect(fn () => app(ExecuteSisAcademicStructureImport::class)->preflight($f['actor'], $batch, []))
        ->toThrow(ValidationException::class);
    expect(fn () => app(ExecuteSisAcademicStructureImport::class)->execute($f['actor'], $batch, []))
        ->toThrow(ValidationException::class);
    expect(fn () => app(ExecuteSisPiiImport::class)->execute($f['actor'], $batch, (string) Str::uuid7(), [], []))
        ->toThrow(ValidationException::class);
    expect(DB::table('tenant_import_batches')->count())->toBe(0)->and(DB::table('tenant_import_plans')->count())->toBe(0)
        ->and(DB::table('students')->count())->toBe(0);
});

it('does not accept forged fresh-database evidence or the old import-rehearsal step', function (): void {
    $f = freshSchoolFixture('managed-evidence', false);
    foreach (['fresh_database', 'import_rehearsal', 'academic_setup', 'launch_readiness', 'owner_identity'] as $step) {
        expect(fn () => app(RecordTenantOnboardingStep::class)->handle($f['actor'], $f['tenantId'], [
            'step_key' => $step, 'evidence_checksum' => hash('sha256', 'forged'), 'completed_at' => now(),
        ]))->toThrow(ValidationException::class);
    }
    expect(DB::table('tenant_onboarding_steps')->count())->toBe(4);
});

it('requires exact setup keys instead of trusting a cached step count', function (): void {
    $f = freshSchoolFixture('exact-steps', false);
    DB::table('tenant_onboarding_runs')->update(['completed_step_count' => 7]);
    expect(fn () => freshSchoolRequest($f))->toThrow(ValidationException::class);
    expect(DB::table('tenant_activation_requests')->count())->toBe(0);
});

it('revalidates current readiness before independent activation approval', function (): void {
    $f = freshSchoolFixture('approval-drift');
    $request = freshSchoolRequest($f);
    DB::table('tenant_onboarding_runs')->update(['blocking_item_count' => 1]);
    $checker = User::query()->create([
        'name' => 'Synthetic Checker', 'email' => 'fresh-drift-checker@example.test', 'password' => 'not-used',
        'platform_role' => 'platform_super_admin', 'status' => 'active',
        'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
    expect(fn () => app(ApproveTenantActivation::class)->handle($checker, $request['request']->id, hash('sha256', 'approval')))
        ->toThrow(ValidationException::class);
    expect(DB::table('tenants')->where('id', $f['tenantId'])->value('status'))->toBe('onboarding')
        ->and(DB::table('tenant_activation_requests')->value('status'))->toBe('pending_approval');
});

it('rejects changed empty-data evidence and unexpected family data before activation', function (): void {
    $f = freshSchoolFixture('empty-data');
    $step = DB::table('tenant_onboarding_steps')->where('step_key', 'fresh_database')->first();
    DB::table('tenant_onboarding_steps')->where('id', $step->id)->update(['evidence_checksum' => hash('sha256', 'changed')]);
    expect(fn () => freshSchoolRequest($f))->toThrow(ValidationException::class);
    DB::table('tenant_onboarding_steps')->where('id', $step->id)->update(['evidence_checksum' => $step->evidence_checksum]);
    DB::table('households')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $f['tenantId'], 'institution_id' => $f['institutionId'],
        'household_number' => 'SYNTHETIC-EXTRA', 'display_name' => 'Synthetic Unexpected Family', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => freshSchoolRequest($f))->toThrow(ValidationException::class);
    expect(DB::table('tenant_activation_requests')->count())->toBe(0);
});

it('denies fresh-school setup to an unauthorized identity', function (): void {
    $f = freshSchoolFixture('unauthorized', false);
    $f['actor']->forceFill(['platform_role' => null])->save();
    expect(fn () => freshSchoolRequest($f))->toThrow(AuthorizationException::class);
    expect(DB::table('tenant_activation_requests')->count())->toBe(0);
});

it('boots tenant numbering and enrolls a newly entered student after independent fresh activation', function (): void {
    $f = freshSchoolFixture('native-first-enrollment');
    $tenantId = $f['tenantId'];
    expect(DB::table('tenant_number_sequences')->where('tenant_id', $tenantId)->count())->toBe(2);
    foreach (['students', 'households', 'guardians', 'student_guardians', 'enrollments'] as $table) {
        expect(DB::table($table)->where('tenant_id', $tenantId)->count())->toBe(0);
    }
    $request = freshSchoolRequest($f);
    $checker = User::query()->create([
        'name' => 'Synthetic Independent Activation Checker',
        'email' => 'native-enrollment-checker@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    app(ApproveTenantActivation::class)->handle($checker, $request['request']->id, null, true);

    // Synthetic authorized school staff, distinct from platform authority. End
    // user invitation, authenticated browser and provider delivery are separate UAT.
    $staff = User::query()->create([
        'name' => 'Synthetic School Registrar',
        'email' => 'native-registrar@example.test',
        'password' => 'not-used-in-test',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantId,
        'user_id' => $staff->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['academics.structure.read', 'sis.students.enroll', 'sis.students.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $sessionId = (string) DB::table('academic_sessions')->where('tenant_id', $tenantId)->value('id');
    $sectionId = (string) DB::table('academic_sections')->where('tenant_id', $tenantId)->value('id');
    $headers = [
        'X-Tenant-ID' => $tenantId,
        'X-Institution-ID' => $f['institutionId'],
        'X-Campus-ID' => $f['campusId'],
        'X-Academic-Session-ID' => $sessionId,
    ];
    Sanctum::actingAs($staff, ['tenant:'.$tenantId, 'tenant:access']);

    $structure = $this->getJson('/api/v1/academics/structure', $headers)
        ->assertOk()
        ->assertJsonPath('data.attributes.totals.active_enrollments', 0);
    $studentSequence = $structure->json('data.attributes.number_sequences.student');
    $householdSequence = $structure->json('data.attributes.number_sequences.household');
    expect($studentSequence)->toBeString()->and($householdSequence)->toBeString();

    $input = [
        'student_number_sequence_id' => $studentSequence,
        'household_number_sequence_id' => $householdSequence,
        'period_key' => '2026-27',
        'given_name' => 'Synthetic',
        'family_name' => 'Learner',
        'date_of_birth' => '2018-04-18',
        'admitted_on' => '2026-09-01',
        'household_name' => 'Synthetic New Household',
        'guardian_given_name' => 'Synthetic',
        'guardian_family_name' => 'Guardian',
        'guardian_email' => 'guardian-native@example.test',
        'guardian_relationship' => 'parent',
        'academic_section_id' => $sectionId,
        'roll_number' => 'G1-A-001',
    ];
    $enrollmentHeaders = [
        ...$headers, 'Idempotency-Key' => 'fresh-native-student-2026-001',
    ];
    $first = $this->postJson('/api/v1/sis/students', $input, $enrollmentHeaders)
        ->assertCreated()
        ->assertJsonPath('data.attributes.student_number', 'STU-2026-27-00001')
        ->assertJsonPath('data.attributes.household.number', 'HH-2026-27-00001');
    $id = $first->json('data.id');
    $this->postJson('/api/v1/sis/students', $input, $enrollmentHeaders)
        ->assertOk()->assertJsonPath('data.id', $id);
    $this->getJson('/api/v1/sis/students', $headers)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/academics/structure', $headers)
        ->assertOk()->assertJsonPath('data.attributes.totals.active_enrollments', 1);

    $reader = User::query()->create([
        'name' => 'Synthetic Academic Read Only', 'email' => 'native-readonly@example.test',
        'password' => 'not-used-in-test', 'status' => 'active',
        'email_verified_at' => now(),
    ]);
    app(PostgresTenantScope::class)->activate($tenantId);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId,
        'user_id' => $reader->getKey(), 'role_key' => 'teacher',
        'permissions' => json_encode(['academics.structure.read'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    Sanctum::actingAs($reader, ['tenant:'.$tenantId, 'tenant:access']);
    $this->getJson('/api/v1/academics/structure', $headers)->assertOk()
        ->assertJsonPath('data.attributes.number_sequences.student', null)
        ->assertJsonPath('data.attributes.number_sequences.household', null);
    $this->postJson('/api/v1/sis/students', $input, [
        ...$headers, 'Idempotency-Key' => 'fresh-readonly-denied-2026',
    ])->assertForbidden();

    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        foreach (['students', 'households', 'guardians', 'student_guardians', 'enrollments', 'sis_student_enrollment_receipts'] as $table) {
            expect(DB::table($table)->where('tenant_id', $tenantId)->count())->toBe(1);
        }
        expect(DB::table('tenant_number_allocations')->where('tenant_id', $tenantId)->count())->toBe(2)
            ->and(DB::table('legacy_record_links')->where('tenant_id', $tenantId)->count())->toBe(0)
            ->and(DB::table('tenant_import_plans')->where('tenant_id', $tenantId)->count())->toBe(0)
            ->and(DB::table('tenant_import_batches')->where('tenant_id', $tenantId)->count())->toBe(0);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});

it('lets a freshly activated school owner enroll MFA via restricted HTTP token and then gain authorized access', function (): void {
    $f = freshSchoolFixture('owner-web-mfa');
    $request = freshSchoolRequest($f);
    app(ApproveTenantActivation::class)->handle($f['actor'], $request['request']->id, null, true);
    $tenantId = $f['tenantId'];

    $credentials = [
        'email' => 'new-owner@example.test',
        'password' => 'Violet!Orbit-5729',
    ];
    $contexts = $this->postJson('/api/v1/auth/school-contexts', $credentials)->assertOk();
    expect($contexts->json('data.attributes.contexts.0.membership.access_state'))->toBe('mfa_enrollment_required');

    $issued = $this->postJson('/api/v1/auth/tokens', [
        ...$credentials,
        'device_name' => 'fresh-owner-mfa-test',
        'tenant_id' => $tenantId,
    ])->assertCreated()->assertJsonPath('data.attributes.tenant_id', $tenantId);
    $bootstrapAbilities = $issued->json('data.attributes.abilities');
    expect($bootstrapAbilities)->toContain('identity:mfa:enroll')
        ->and($bootstrapAbilities)->toContain('tenant:'.$tenantId)
        ->and($bootstrapAbilities)->not->toContain('tenant:access');

    $token = $issued->json('data.attributes.token');
    $headers = [
        'X-Tenant-ID' => $tenantId,
        'X-Institution-ID' => $f['institutionId'],
        'X-Campus-ID' => $f['campusId'],
    ];
    $this->withToken($token)->getJson('/api/v1/sis/students', $headers)->assertForbidden();

    $begin = $this->withToken($token)->postJson('/api/v1/identity/mfa/enrollments', [
        'method' => 'totp',
    ], $headers)->assertCreated();
    $enrollmentId = $begin->json('data.id');
    $uri = $begin->json('meta.activation_payload');
    expect($enrollmentId)->toBeString()->and($uri)->toStartWith('otpauth://totp/');
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $uriParams);
    $secret = $uriParams['secret'] ?? null;
    expect($secret)->toBeString();
    $code = app(TotpVerifier::class)->codeAt((string) $secret, time());

    $verify = $this->withToken($token)->postJson(
        '/api/v1/identity/mfa/enrollments/'.$enrollmentId.'/verify',
        ['challenge_response' => $code],
        $headers,
    )->assertOk()->assertJsonPath('meta.replayed', false);
    expect($verify->json('meta.recovery_codes'))->toHaveCount(10);

    $replayed = $this->withToken($token)->postJson(
        '/api/v1/identity/mfa/enrollments/'.$enrollmentId.'/verify',
        ['challenge_response' => $code],
        $headers,
    )->assertOk()->assertJsonPath('meta.replayed', true);
    expect($replayed->json('meta.recovery_codes'))->toBe([]);

    $contexts = $this->postJson('/api/v1/auth/school-contexts', $credentials)->assertOk();
    expect($contexts->json('data.attributes.contexts.0.membership.access_state'))->toBe('ready');

    $normal = $this->postJson('/api/v1/auth/tokens', [
        ...$credentials,
        'device_name' => 'fresh-owner-normal-login',
        'tenant_id' => $tenantId,
        'mfa_code' => $code,
    ])->assertCreated();
    expect($normal->json('data.attributes.abilities'))->toContain('tenant:access')
        ->and($normal->json('data.attributes.abilities'))->toContain('role:tenant_owner')
        ->and($normal->json('data.attributes.abilities'))->not->toContain('identity:mfa:enroll');

    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        expect(DB::table('tenant_memberships')->where('role_key', 'tenant_owner')->value('status'))->toBe('active')
            ->and(DB::table('mfa_enrollments')->where('status', 'verified')->count())->toBe(1)
            ->and(DB::table('students')->count())->toBe(0)
            ->and(DB::table('households')->count())->toBe(0);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});
