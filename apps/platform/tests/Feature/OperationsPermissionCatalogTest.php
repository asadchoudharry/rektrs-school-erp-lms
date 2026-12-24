<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Onboarding\Actions\ApproveTenantActivation;
use App\Domain\Onboarding\Actions\ClaimFreshSchoolOwner;
use App\Domain\Onboarding\Actions\ConfigureFreshSchoolAcademics;
use App\Domain\Onboarding\Actions\InviteFreshSchoolOwner;
use App\Domain\Onboarding\Actions\RequestTenantActivation;
use App\Domain\Onboarding\Actions\VerifyFreshSchoolLaunchReadiness;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Regression coverage for the Lane 3 pilot finding: seventeen operations
 * permissions were authorized by actions and form requests but were never
 * Gate-defined, so Laravel denied them to every tenant user — including an
 * owner whose membership carries ['*'] — and the whole Operations write
 * surface (employees, payroll preparation, library returns, …) answered 403.
 */
function operationsCatalogFixture(string $label): array
{
    $actor = User::query()->create([
        'name' => 'Operations Catalog Operator', 'email' => 'ops-catalog-operator-'.$label.'@example.test',
        'password' => 'not-used-in-test', 'platform_role' => 'platform_super_admin',
        'status' => 'active', 'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
    Plan::query()->create(['code' => 'ops-catalog-'.$label, 'name' => 'Operations Catalog Plan',
        'billing_intervals' => [], 'features' => [], 'limits' => [], 'is_active' => true]);
    $created = app(ProvisionTenant::class)->handle($actor, [
        'legal_name' => 'Operations Catalog School', 'slug' => 'ops-catalog-'.$label, 'plan_code' => 'ops-catalog-'.$label,
        'data_region' => 'pk-south', 'currency' => 'PKR', 'locale' => 'en-PK', 'timezone' => 'Asia/Karachi',
        'institution_name' => 'Operations Catalog Institution', 'campus_name' => 'Main', 'campus_code' => 'MAIN',
        'owner_email' => 'ops-catalog-owner-'.$label.'@example.test',
    ], 'ops-catalog-provision-'.$label);
    $tenantId = $created['tenant']->getKey();
    app(PostgresTenantScope::class)->activate($tenantId);
    $institutionId = DB::table('institutions')->where('tenant_id', $tenantId)->value('id');
    $campusId = DB::table('campuses')->where('tenant_id', $tenantId)->value('id');
    app(TenantContext::class)->initialize(tenantId: $tenantId, institutionId: $institutionId, campusId: $campusId);

    // Tenant-scoped routes only resolve for active tenants, so complete the
    // fresh-school activation through the onboarding actions, as the repo's
    // own onboarding fixture does.
    $invitation = app(InviteFreshSchoolOwner::class)->handle($actor, $tenantId, [
        'invitation_key' => 'ops-catalog-claim-'.$tenantId,
        'email' => 'ops-catalog-owner-'.$label.'@example.test',
        'expires_at' => now()->addDay()->toIso8601String(),
    ]);
    app(ClaimFreshSchoolOwner::class)->handle($tenantId, [
        'invitation_id' => $invitation['invitation']->getKey(),
        'invitation_token' => $invitation['invitation_token'],
        'email' => 'ops-catalog-owner-'.$label.'@example.test',
        'name' => 'Operations Catalog Owner',
        'password' => 'Violet!Orbit-5729',
    ]);
    app(ConfigureFreshSchoolAcademics::class)->handle($actor, $tenantId, [
        'session' => ['code' => '2026-27', 'name' => 'Operations Catalog Year',
            'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30'],
        'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
        'classes' => [
            ['code' => 'G1', 'name' => 'Grade One', 'sections' => [
                ['code' => 'A', 'name' => 'Section A', 'capacity' => 30],
            ]],
        ],
    ]);
    app(VerifyFreshSchoolLaunchReadiness::class)->handle($actor, $tenantId);
    $request = app(RequestTenantActivation::class)->handle($actor, $tenantId, [
        'request_key' => 'ops-catalog-activation-'.$tenantId, 'readiness_checksum' => hash('sha256', $tenantId),
    ]);
    app(ApproveTenantActivation::class)->handle($actor, $request['request']->id, null, true);

    $member = function (string $label, array $permissions) use ($tenantId): User {
        app(PostgresTenantScope::class)->activate($tenantId);
        $user = User::query()->create([
            'name' => 'Operations Catalog '.$label, 'email' => 'ops-catalog-member-'.$label.'@example.test',
            'password' => 'not-used-in-test', 'status' => 'active', 'email_verified_at' => now(),
        ]);
        DB::table('tenant_memberships')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'user_id' => $user->getKey(),
            'role_key' => 'institution_admin',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'status' => 'active',
            'accepted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    };

    return compact('tenantId', 'institutionId', 'campusId', 'member');
}

it('defines every operations permission the actions authorize', function (): void {
    $f = operationsCatalogFixture('catalog');
    $owner = ($f['member'])('owner', ['*']);
    foreach ([
        'operations.employees.create',
        'operations.employees.transition',
        'operations.front_office.visits.register',
        'operations.front_office.visits.transition',
        'operations.hostel.allocate',
        'operations.hostel.leave.decide',
        'operations.leave.decide',
        'operations.library.fines.post',
        'operations.library.reservations.create',
        'operations.library.return',
        'operations.payroll.exports.generate',
        'operations.payroll.prepare',
        'operations.procurement.requisitions.create',
        'operations.procurement.requisitions.decide',
        'operations.recruitment.manage',
        'operations.service_desk.tickets.create',
        'operations.transport.location.record',
    ] as $permission) {
        expect(Gate::forUser($owner)->allows($permission))->toBeTrue($permission);
    }
    $reader = ($f['member'])('reader', ['operations.people.read']);
    expect(Gate::forUser($reader)->allows('operations.employees.create'))->toBeFalse();
});

it('lets an authorized member register an employee over HTTP and denies an unauthorized one', function (): void {
    $f = operationsCatalogFixture('http');
    $headers = [
        'X-Tenant-ID' => $f['tenantId'],
        'X-Institution-ID' => $f['institutionId'],
        'X-Campus-ID' => $f['campusId'],
    ];
    $payload = fn (string $suffix): array => [
        'employee_number' => 'EMP-'.$suffix,
        'display_name' => 'Catalog Teacher '.$suffix,
        'department_code' => 'PRIMARY',
        'designation_code' => 'TEACHER',
        'employment_type' => 'permanent',
        'joined_on' => '2026-08-15',
        'event_key' => 'ops-catalog-employee-'.$suffix,
        'evidence_checksum' => hash('sha256', 'ops-catalog-employee-'.$suffix),
    ];

    $hr = ($f['member'])('hr', ['operations.employees.create']);
    Sanctum::actingAs($hr, ['tenant:'.$f['tenantId'], 'tenant:access']);
    $this->postJson('/api/v1/operations/employees', $payload('001'), $headers)->assertCreated();

    $reader = ($f['member'])('reader2', ['operations.people.read']);
    Sanctum::actingAs($reader, ['tenant:'.$f['tenantId'], 'tenant:access']);
    $this->postJson('/api/v1/operations/employees', $payload('002'), $headers)->assertForbidden();
});
