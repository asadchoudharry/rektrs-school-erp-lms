<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Runtime\Models\RuntimeProbeReceipt;
use App\Domain\Sis\Models\Student;
use App\Jobs\Runtime\RecordRuntimeProbe;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantSupportAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function activateRuntimeTenant(array $tenant): void
{
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();
    app(PostgresTenantScope::class)->activate($tenant['tenant_id']);
    app(TenantContext::class)->initialize(
        tenantId: $tenant['tenant_id'],
        institutionId: $tenant['institution_id'],
        campusId: $tenant['campus_id'],
    );
}

it('runs PostgreSQL as a non-superuser role that cannot bypass RLS', function (): void {
    expect(DB::getDriverName())->toBe('pgsql');

    $role = DB::selectOne(
        <<<'SQL'
            SELECT rolname, rolsuper, rolbypassrls
            FROM pg_roles
            WHERE rolname = current_user
        SQL,
    );

    expect($role)->not->toBeNull()
        ->and((bool) $role->rolsuper)->toBeFalse()
        ->and((bool) $role->rolbypassrls)->toBeFalse();
});

it('forces RLS and installs a policy on every tenant-owned table', function (): void {
    $canonicalPredicate = "((tenant_id)::text=nullif(current_setting('app.tenant_id'::text,true),''::text))";
    $result = DB::selectOne(
        <<<'SQL'
            SELECT count(*) AS missing_controls
            FROM pg_class tables
            JOIN pg_namespace namespaces ON namespaces.oid = tables.relnamespace
            WHERE namespaces.nspname = current_schema()
              AND tables.relkind = 'r'
              AND EXISTS (
                SELECT 1
                FROM information_schema.columns columns
                WHERE columns.table_schema = namespaces.nspname
                  AND columns.table_name = tables.relname
                  AND columns.column_name = 'tenant_id'
              )
              AND (
                NOT tables.relrowsecurity
                OR NOT tables.relforcerowsecurity
                OR 1 <> (
                    SELECT count(*)
                    FROM pg_policies policies
                    WHERE policies.schemaname = namespaces.nspname
                      AND policies.tablename = tables.relname
                )
                OR NOT EXISTS (
                    SELECT 1
                    FROM pg_policies policies
                    WHERE policies.schemaname = namespaces.nspname
                      AND policies.tablename = tables.relname
                      AND policies.policyname = 'tenant_isolation'
                      AND policies.permissive = 'PERMISSIVE'
                      AND policies.cmd = 'ALL'
                      AND regexp_replace(lower(policies.qual), '[[:space:]]+', '', 'g') = ?
                      AND regexp_replace(lower(policies.with_check), '[[:space:]]+', '', 'g') = ?
                )
              )
        SQL,
        [$canonicalPredicate, $canonicalPredicate],
    );

    expect((int) $result->missing_controls)->toBe(0);
});

it('isolates Eloquent, raw SQL, HTTP, cache and queued work between tenants', function (): void {
    $tenantA = runtimeTenantContext('runtime-a');
    $student = Student::query()->create([
        'institution_id' => $tenantA['institution_id'],
        'student_number' => 'RUNTIME-A-001',
        'given_name' => 'Synthetic',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    app(TenantCache::class)->put('dashboard-metric', 'tenant-a-only', 300);

    $tenantB = runtimeTenantContext('runtime-b');

    expect(Student::query()->find($student->getKey()))->toBeNull()
        ->and(DB::table('students')->where('id', $student->getKey())->exists())->toBeFalse()
        ->and(app(TenantCache::class)->get('dashboard-metric'))->toBeNull();

    Sanctum::actingAs($tenantA['actor'], ["tenant:{$tenantA['tenant_id']}", 'tenant:access']);

    $this->withHeaders([
        ...$tenantB['headers'],
        'Idempotency-Key' => 'runtime-foreign-student-0001',
    ])->postJson(
        "/api/v1/sis/students/{$student->getKey()}/withdrawals",
        [
            'effective_on' => '2026-08-02',
            'reason' => 'Synthetic cross-tenant rejection probe.',
        ],
    )->assertForbidden();

    activateRuntimeTenant($tenantA);
    expect(Student::query()->findOrFail($student->getKey())->status)->toBe('active')
        ->and(DB::table('student_lifecycle_events')
            ->where('student_id', $student->getKey())
            ->exists())->toBeFalse();

    RecordRuntimeProbe::dispatch($tenantA['tenant_id'], 'runtime-queue-a');
    expect(Queue::connection('redis')->size('runtime'))->toBe(1);

    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();

    expect(Artisan::call('queue:work', [
        'connection' => 'redis',
        '--queue' => 'runtime',
        '--once' => true,
        '--stop-when-empty' => true,
    ]))->toBe(0);

    activateRuntimeTenant($tenantA);
    expect(RuntimeProbeReceipt::query()
        ->where('probe_key_hash', hash('sha256', 'runtime-queue-a'))
        ->exists())->toBeTrue();

    activateRuntimeTenant($tenantB);
    expect(RuntimeProbeReceipt::query()
        ->where('probe_key_hash', hash('sha256', 'runtime-queue-a'))
        ->exists())->toBeFalse();
});

it('binds tenant-domain authorization to the selected membership instead of a global role', function (): void {
    $tenantA = runtimeTenantContext('tenant-permission-a');
    $actor = $tenantA['actor'];
    $actor->forceFill(['platform_role' => 'teacher'])->save();

    $tenantB = runtimeTenantContext('tenant-permission-b');
    activateRuntimeTenant($tenantB);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantB['tenant_id'],
        'user_id' => $actor->getKey(),
        'role_key' => 'guardian',
        'permissions' => json_encode(['family_engagement.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(Gate::forUser($actor)->allows('family_engagement.read'))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('curriculum.lesson.deliver'))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('wellbeing.clinical'))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('campus_safety.command'))->toBeTrue()
        ->and(Gate::forUser($actor)->denies('career.placement'))->toBeTrue();

    Sanctum::actingAs($actor, ["tenant:{$tenantB['tenant_id']}", 'tenant:access']);
    $this->withHeaders($tenantB['headers'])
        ->getJson('/api/v1/curriculum-quality/catalog')
        ->assertForbidden();
});

it('requires an approved request-scoped support grant for platform superadmin tenant actions', function (): void {
    $tenant = runtimeTenantContext('support-gate');
    $superadmin = User::query()->create([
        'name' => 'Platform Superadmin',
        'email' => 'platform-superadmin@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);

    expect(Gate::forUser($superadmin)->denies('curriculum.manage'))->toBeTrue();

    app(TenantSupportAccess::class)->approve($tenant['tenant_id']);
    expect(Gate::forUser($superadmin)->allows('curriculum.manage'))->toBeTrue();

    app(TenantSupportAccess::class)->clear();
    expect(Gate::forUser($superadmin)->denies('curriculum.manage'))->toBeTrue();
});
