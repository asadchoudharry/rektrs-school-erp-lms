<?php

use App\Contracts\Tenancy\TenantContext;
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
