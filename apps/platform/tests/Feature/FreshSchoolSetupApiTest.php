<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function freshApiOperator(string $label, string $role = 'platform_super_admin'): User
{
    return User::query()->create([
        'name' => 'Synthetic Setup Operator', 'email' => $label.'@example.test', 'password' => 'test-only',
        'platform_role' => $role, 'status' => 'active', 'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
}

function freshApiSchool(string $label): array
{
    $actor = freshApiOperator('setup-'.$label);
    Plan::query()->create(['code' => 'api-'.$label, 'name' => 'Synthetic Fresh Plan',
        'billing_intervals' => [], 'features' => [], 'limits' => [], 'is_active' => true]);
    $ownerEmail = 'fresh-owner-'.$label.'@example.test';
    $result = app(ProvisionTenant::class)->handle($actor, [
        'legal_name' => 'Synthetic Fresh School', 'slug' => 'api-'.$label, 'plan_code' => 'api-'.$label,
        'data_region' => 'pk-south', 'currency' => 'PKR', 'locale' => 'en-PK', 'timezone' => 'Asia/Karachi',
        'institution_name' => 'Synthetic Institution', 'campus_name' => 'Main', 'campus_code' => 'MAIN',
        'owner_email' => $ownerEmail,
    ], 'api-fresh-provision-'.$label);
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();

    return ['actor' => $actor, 'tenant' => $result['tenant'], 'ownerEmail' => $ownerEmail];
}

function freshApiLogin(User $actor): void
{
    Sanctum::actingAs($actor, ['platform:operator', 'platform-role:'.$actor->platform_role]);
}

function freshApiAcademicInput(): array
{
    return [
        'session' => ['code' => '2026-27', 'name' => 'Synthetic Academic Year',
            'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30'],
        'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
        'classes' => [
            ['code' => 'G1', 'name' => 'Grade One', 'sections' => [
                ['code' => 'A', 'name' => 'Section A', 'capacity' => 30],
            ]],
        ],
    ];
}

function freshApiComplete(object $test, string $tenantId, string $ownerEmail): void
{
    $invitation = $test->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/owner-invitations', [
        'invitation_key' => 'owner-claim-'.$tenantId,
        'email' => $ownerEmail,
        'expires_at' => now()->addDay()->toIso8601String(),
    ])->assertCreated();
    $test->postJson('/api/v1/auth/fresh-school-owner/claim', [
        'tenant_id' => $tenantId,
        'invitation_id' => $invitation->json('data.id'),
        'invitation_token' => $invitation->json('meta.invitation_token'),
        'email' => $ownerEmail,
        'name' => 'Synthetic Fresh Owner',
        'password' => 'Violet!Orbit-5729',
    ])->assertCreated()->assertJsonPath('data.status', 'pending_mfa');
    $test->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/academic-configuration',
        freshApiAcademicInput())->assertCreated()->assertJsonPath('data.step_key', 'academic_setup');
    $test->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/launch-preflight', [])
        ->assertCreated()->assertJsonPath('data.step_key', 'launch_readiness');
}

function freshApiRequest(object $test, string $tenantId): string
{
    return $test->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/activation-requests', [
        'request_key' => 'api-activation-'.$tenantId, 'readiness_checksum' => hash('sha256', 'ready-'.$tenantId),
    ])->assertCreated()->assertJsonPath('data.status', 'pending_approval')->json('data.id');
}

it('completes fresh school setup through global platform HTTP routes before tenant activation', function (): void {
    $f = freshApiSchool('positive');
    $id = $f['tenant']->getKey();
    freshApiLogin($f['actor']);
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.onboarding.data_setup_mode', 'fresh_start')
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.empty_database_verified', true)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.can_request_activation', false)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.can_configure_academics', false)
        ->assertJsonCount(0, 'data.attributes.portfolio.fresh_setup.recordable_steps');
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests', [
        'request_key' => 'incomplete-activation-'.$id, 'readiness_checksum' => hash('sha256', 'incomplete'),
    ])->assertUnprocessable();
    freshApiComplete($this, $id, $f['ownerEmail']);
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonCount(7, 'data.attributes.portfolio.fresh_setup.completed_steps')
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.can_request_activation', true)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.academic_integrity', true)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.academic_configuration.class_count', 1);
    $requestId = freshApiRequest($this, $id);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests', [
        'request_key' => 'api-activation-'.$id, 'readiness_checksum' => hash('sha256', 'ready-'.$id),
    ])->assertOk()->assertJsonPath('meta.replayed', true);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests', [
        'request_key' => 'different-activation-'.$id, 'readiness_checksum' => hash('sha256', 'ready-'.$id),
    ])->assertUnprocessable();
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activation_requests.0.can_approve', true);
    $approval = '/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests/'.$requestId.'/approval';
    $this->postJson($approval, [])->assertUnprocessable();
    $approved = $this->postJson($approval, ['approval_confirmed' => true])
        ->assertOk()->assertJsonPath('data.status', 'approved');
    expect($approved->getContent())->not->toContain('requested_by_hash')->not->toContain('evidence_checksum');
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.status', 'active')
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activated', true)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.empty_database_verified', null)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.academic_integrity', null);
    expect(DB::selectOne("select current_setting('app.tenant_id', true) as tenant_scope")->tenant_scope)->toBe('');
    // Fresh means empty at activation, not an ongoing ban on newly created school records.
    app(PostgresTenantScope::class)->activate($id);
    try {
        DB::table('households')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $id, 'institution_id' => DB::table('institutions')->value('id'),
            'household_number' => 'SYNTHETIC-NEW', 'display_name' => 'Synthetic New Family', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
    app(PostgresTenantScope::class)->activate($id);
    try {
        // An active school is free to change academic structures through normal
        // school workflows without triggering an old onboarding preflight alarm.
        DB::table('academic_classes')->where('tenant_id', $id)->update(['name' => 'Grade One Updated']);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activated', true)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.empty_database_verified', null)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.academic_integrity', null)
        ->assertJsonCount(0, 'data.attributes.portfolio.fresh_setup.recordable_steps');
    // Fresh setup authority does not grant ordinary tenant access after activation.
    $this->postJson('/api/v1/platform/onboarding/tenants/'.$id.'/steps', [
        'step_key' => 'owner_identity', 'evidence_checksum' => hash('sha256', 'ordinary'), 'completed_at' => now()->toIso8601String(),
    ], ['X-Tenant-ID' => $id])->assertForbidden();
});

it('keeps platform onboarding-manager and super-admin approval permissions distinct', function (): void {
    $f = freshApiSchool('roles');
    $id = $f['tenant']->getKey();
    $manager = freshApiOperator('setup-manager', 'platform_onboarding_admin');
    freshApiLogin($manager);
    freshApiComplete($this, $id, $f['ownerEmail']);
    $requestId = freshApiRequest($this, $id);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests/'.$requestId.'/approval', [
        'approval_evidence_checksum' => hash('sha256', 'not-permitted'),
    ])->assertForbidden();
    freshApiLogin(freshApiOperator('setup-read-only', 'platform_support_admin'));
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.can_request_activation', false)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activation_requests.0.can_approve', false);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/steps', [
        'step_key' => 'academic_setup', 'evidence_checksum' => hash('sha256', 'denied'), 'completed_at' => now()->toIso8601String(),
    ])->assertForbidden();
    $manager->forceFill(['platform_mfa_verified_at' => null])->save();
    freshApiLogin($manager);
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertForbidden();
});

it('binds activation approval to the route school and clears scope after rejection', function (): void {
    $a = freshApiSchool('scope-a');
    $b = freshApiSchool('scope-b');
    $id = $a['tenant']->getKey();
    $other = $b['tenant']->getKey();
    freshApiLogin($a['actor']);
    freshApiComplete($this, $id, $a['ownerEmail']);
    $requestId = freshApiRequest($this, $id);
    freshApiLogin($b['actor']);
    $this->postJson('/api/v1/platform/tenants/'.$other.'/fresh-setup/activation-requests/'.$requestId.'/approval', [
        'approval_evidence_checksum' => hash('sha256', 'wrong-school'),
    ], ['X-Tenant-ID' => $id])->assertNotFound();
    $this->getJson('/api/v1/platform/tenants/'.$other)->assertOk()
        ->assertJsonCount(0, 'data.attributes.portfolio.fresh_setup.activation_requests')
        ->assertJsonCount(4, 'data.attributes.portfolio.fresh_setup.completed_steps');
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activation_requests.0.status', 'pending_approval');
    expect(DB::selectOne("select current_setting('app.tenant_id', true) as tenant_scope")->tenant_scope)->toBe('');
});

it('rechecks empty data and readiness at HTTP approval without trusting cached counts', function (): void {
    $f = freshApiSchool('drift');
    $id = $f['tenant']->getKey();
    freshApiLogin($f['actor']);
    freshApiComplete($this, $id, $f['ownerEmail']);
    $requestId = freshApiRequest($this, $id);
    $scope = app(PostgresTenantScope::class);
    $scope->activate($id);
    try {
        DB::table('households')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $id, 'institution_id' => DB::table('institutions')->value('id'),
            'household_number' => 'SYNTHETIC-DRIFT', 'display_name' => 'Synthetic Drift', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    } finally {
        $scope->clear();
    }
    freshApiLogin(freshApiOperator('drift-checker'));
    $detail = $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.empty_database_verified', false)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activation_requests.0.can_approve', false);
    expect($detail->getContent())->not->toContain('Synthetic Drift')->not->toContain('requested_by_hash')->not->toContain('evidence_checksum');
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests/'.$requestId.'/approval', [
        'approval_evidence_checksum' => hash('sha256', 'drift'),
    ])->assertUnprocessable();
});

it('rejects tenant identities system-managed evidence and historical contracts', function (): void {
    $f = freshApiSchool('contract');
    $id = $f['tenant']->getKey();
    $payload = ['step_key' => 'owner_identity', 'evidence_checksum' => hash('sha256', 'contract'), 'completed_at' => now()->toIso8601String()];
    $tenantUser = User::query()->create(['name' => 'Synthetic Tenant Identity', 'email' => 'tenant-api@example.test',
        'password' => 'test-only', 'status' => 'active', 'email_verified_at' => now()]);
    Sanctum::actingAs($tenantUser, ['tenant:'.$id, 'tenant:access']);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/steps', $payload)->assertForbidden();
    freshApiLogin($f['actor']);
    foreach (['fresh_database', 'import_rehearsal'] as $key) {
        $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/steps', array_replace($payload, ['step_key' => $key]))->assertUnprocessable();
    }
    app(PostgresTenantScope::class)->activate($id);
    DB::table('tenant_onboarding_runs')->where('tenant_id', $id)->update(['data_setup_mode' => 'legacy_import']);
    app(PostgresTenantScope::class)->clear();
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/steps', $payload)->assertNotFound();
    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()->assertJsonPath('data.attributes.portfolio.fresh_setup', null);
});

it('persists native academics once, replays exact input and rejects forged manual evidence', function (): void {
    $f = freshApiSchool('native-academic');
    $id = $f['tenant']->getKey();
    freshApiLogin($f['actor']);
    freshApiComplete($this, $id, $f['ownerEmail']);
    $url = '/api/v1/platform/tenants/'.$id.'/fresh-setup/academic-configuration';
    $this->postJson($url, freshApiAcademicInput())
        ->assertOk()->assertJsonPath('meta.replayed', true);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/launch-preflight', [])
        ->assertOk()->assertJsonPath('meta.replayed', true);

    $changed = freshApiAcademicInput();
    $changed['classes'][0]['code'] = 'G2';
    $this->postJson($url, $changed)->assertUnprocessable();
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/steps', [
        'step_key' => 'academic_setup',
        'evidence_checksum' => hash('sha256', 'forged'),
        'completed_at' => now()->toIso8601String(),
    ])->assertUnprocessable();
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/steps', [
        'step_key' => 'launch_readiness',
        'evidence_checksum' => hash('sha256', 'forged'),
        'completed_at' => now()->toIso8601String(),
    ])->assertUnprocessable();

    app(PostgresTenantScope::class)->activate($id);
    try {
        foreach (['academic_sessions', 'academic_programs', 'academic_classes', 'academic_sections'] as $table) {
            expect(DB::table($table)->where('tenant_id', $id)->count())->toBe(1);
        }
        foreach (['students', 'households', 'guardians', 'enrollments'] as $table) {
            expect(DB::table($table)->where('tenant_id', $id)->count())->toBe(0);
        }
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});

it('requires owner claim and validates academic class and section uniqueness before writes', function (): void {
    $f = freshApiSchool('native-invalid');
    $id = $f['tenant']->getKey();
    freshApiLogin($f['actor']);
    $url = '/api/v1/platform/tenants/'.$id.'/fresh-setup/academic-configuration';
    $this->postJson($url, freshApiAcademicInput())->assertUnprocessable();
    $input = freshApiAcademicInput();
    $input['classes'][] = $input['classes'][0];
    $this->postJson($url, $input)->assertUnprocessable();
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/launch-preflight', [])
        ->assertUnprocessable();
    app(PostgresTenantScope::class)->activate($id);
    try {
        expect(DB::table('academic_sessions')->count())->toBe(0);
        expect(DB::table('academic_classes')->count())->toBe(0);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});

it('blocks activation when real class data changes after preflight', function (): void {
    $f = freshApiSchool('native-drift');
    $id = $f['tenant']->getKey();
    freshApiLogin($f['actor']);
    freshApiComplete($this, $id, $f['ownerEmail']);
    app(PostgresTenantScope::class)->activate($id);
    try {
        DB::table('academic_classes')->where('tenant_id', $id)->update(['name' => 'Tampered Class']);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }

    $this->getJson('/api/v1/platform/tenants/'.$id)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.academic_integrity', false)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.activation_ready', false);
    $this->postJson('/api/v1/platform/tenants/'.$id.'/fresh-setup/activation-requests', [
        'request_key' => 'drift-check-'.$id,
        'readiness_checksum' => hash('sha256', 'stale'),
    ])->assertUnprocessable();
});

it('lets a claimed owner configure only first school academics before activation', function (): void {
    $school = freshApiSchool('owner-self-service');
    $tenantId = (string) $school['tenant']->getKey();
    freshApiLogin($school['actor']);
    $invitation = $this->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/owner-invitations', [
        'invitation_key' => 'owner-self-setup-'.$tenantId,
        'email' => $school['ownerEmail'],
        'expires_at' => now()->addDay()->toIso8601String(),
    ])->assertCreated();

    $this->postJson('/api/v1/auth/fresh-school-owner/claim', [
        'tenant_id' => $tenantId,
        'invitation_id' => $invitation->json('data.id'),
        'invitation_token' => $invitation->json('meta.invitation_token'),
        'email' => $school['ownerEmail'],
        'name' => 'Synthetic Owner of Fresh School',
        'password' => 'Violet!Orbit-5729',
    ])->assertCreated();

    $credentials = [
        'tenant_id' => $tenantId,
        'email' => $school['ownerEmail'],
        'password' => 'Violet!Orbit-5729',
    ];
    $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', [
        ...$credentials, 'password' => 'incorrect-password',
    ])->assertUnprocessable();
    $issued = $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', $credentials)
        ->assertCreated()
        ->assertJsonPath('data.tenant_id', $tenantId)
        ->assertJsonPath('meta.token_disclosure', 'one_time');
    expect($issued->json('data.abilities'))->toContain('onboarding:academic-setup')
        ->toContain('onboarding:tenant:'.$tenantId)
        ->not->toContain('tenant:access');

    $owner = User::query()->where('email', $school['ownerEmail'])->firstOrFail();
    Sanctum::actingAs($owner, ['onboarding:academic-setup', 'onboarding:tenant:'.$tenantId]);
    $headers = ['X-Onboarding-Tenant-ID' => $tenantId];

    $this->getJson('/api/v1/auth/fresh-school-owner/setup-status', $headers)
        ->assertOk()->assertJsonPath('data.status', 'awaiting_academic_setup');
    $this->postJson('/api/v1/sis/students', [], [
        ...$headers, 'X-Tenant-ID' => $tenantId,
    ])->assertNotFound();

    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', freshApiAcademicInput(), $headers)
        ->assertCreated()->assertJsonPath('data.step_key', 'academic_setup')
        ->assertJsonPath('meta.replayed', false);
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', freshApiAcademicInput(), $headers)
        ->assertOk()->assertJsonPath('meta.replayed', true);
    $this->getJson('/api/v1/auth/fresh-school-owner/setup-status', $headers)
        ->assertOk()->assertJsonPath('data.status', 'academic_setup_completed')
        ->assertJsonPath('data.academic_configuration.class_count', 1)
        ->assertJsonPath('data.academic_configuration.section_count', 1);

    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', [
        ...freshApiAcademicInput(), 'program' => ['code' => 'DIFFERENT', 'name' => 'Changed Program'],
    ], $headers)->assertUnprocessable();

    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        foreach (['students', 'households', 'guardians', 'enrollments', 'tenant_import_plans'] as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
        expect(DB::table('tenant_onboarding_steps')->where('step_key', 'academic_setup')->count())->toBe(1);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
    expect(DB::table('tenants')->where('id', $tenantId)->value('status'))->toBe('onboarding');
});

it('denies ordinary school bearer and cross-tenant owner prelaunch academic writes', function (): void {
    $school = freshApiSchool('owner-setup-denials');
    $tenantId = (string) $school['tenant']->getKey();
    $owner = User::query()->create([
        'name' => 'Synthetic Non-claimant',
        'email' => 'nonclaimant@example.test',
        'password' => 'Violet!Orbit-5729',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    Sanctum::actingAs($owner, ['onboarding:academic-setup', 'onboarding:tenant:'.$tenantId]);
    $headers = ['X-Onboarding-Tenant-ID' => $tenantId];
    $this->getJson('/api/v1/auth/fresh-school-owner/setup-status', $headers)->assertForbidden();
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', freshApiAcademicInput(), $headers)
        ->assertForbidden();

    Sanctum::actingAs($owner, ['tenant:'.$tenantId, 'tenant:access']);
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', freshApiAcademicInput(), $headers)
        ->assertForbidden();
    $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', [
        'tenant_id' => $tenantId, 'email' => 'nonclaimant@example.test',
        'password' => 'Violet!Orbit-5729',
    ])->assertForbidden();

    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        foreach (['academic_sessions', 'academic_classes', 'academic_sections'] as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});
