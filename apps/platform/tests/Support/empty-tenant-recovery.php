<?php

// Invoked only by the isolated local recovery harness. No application route.
use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Onboarding\Actions\ApproveTenantActivation;
use App\Domain\Onboarding\Actions\ClaimFreshSchoolOwner;
use App\Domain\Onboarding\Actions\ConfigureFreshSchoolAcademics;
use App\Domain\Onboarding\Actions\InviteFreshSchoolOwner;
use App\Domain\Onboarding\Actions\RequestTenantActivation;
use App\Domain\Onboarding\Actions\VerifyFreshSchoolLaunchReadiness;
use App\Domain\Onboarding\Support\FreshSchoolDatabase;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): void {
    $details = $exception instanceof ValidationException
        ? json_encode($exception->errors(), JSON_THROW_ON_ERROR) : $exception->getMessage();
    fwrite(STDERR, $exception::class.': '.$details."\n");
    exit(1);
});

function recoveryAssert(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function recoveryRejected(Closure $operation): bool
{
    try {
        $operation();
    } catch (ValidationException) {
        return true;
    }

    return false;
}

/** @return array<string,string> */
function recoveryPayload(string $suffix): array
{
    return [
        'legal_name' => 'Synthetic Recovery School '.$suffix,
        'slug' => 'synthetic-recovery-'.$suffix,
        'plan_code' => 'synthetic-recovery',
        'data_region' => 'pk-south', 'currency' => 'PKR', 'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi', 'institution_name' => 'Synthetic Recovery Institution',
        'campus_name' => 'Synthetic Main', 'campus_code' => 'MAIN',
        'owner_email' => 'synthetic-owner-'.$suffix.'@example.test',
    ];
}

/** @return array{rows:int,sha256:string} */
function recoveryTable(string $table): array
{
    recoveryAssert(preg_match('/^[a-z_][a-z0-9_]*$/D', $table) === 1, 'Invalid table identifier');
    $rows = DB::select('SELECT row_to_json(t)::text AS row FROM "'.$table.'" t ORDER BY row_to_json(t)::text');

    return ['rows' => count($rows), 'sha256' => hash('sha256', implode("\n", array_column($rows, 'row')))];
}

try {
    $host = (string) config('database.connections.pgsql.host');
    $database = (string) config('database.connections.pgsql.database');
    $recoveryRoot = (string) getenv('REKTRS_RECOVERY_ROOT');
    recoveryAssert(getenv('REKTRS_SYNTHETIC_RECOVERY') === 'yes' && $app->environment('testing')
        && config('database.default') === 'pgsql'
        && $host === '127.0.0.1'
        && (int) config('database.connections.pgsql.port') >= 20000
        && preg_match('#^'.preg_quote(sys_get_temp_dir(), '#').'/rektrs-empty-recovery-[^/]+$#D', $recoveryRoot) === 1
        && is_dir($recoveryRoot.'/cluster')
        && preg_match('/^rektrs_empty_[a-f0-9]{12}_(source|restored)$/D', $database) === 1,
        'Recovery fixture requires the synthetic harness private cluster and database');
    recoveryAssert(config('mail.default') === 'array' && config('queue.default') === 'sync', 'Outbound providers must be disabled');
    $role = DB::selectOne('SELECT current_user AS name, rolsuper AS super, rolbypassrls AS bypass FROM pg_roles WHERE rolname = current_user');
    recoveryAssert($role->name === 'school_app' && ! $role->super && ! $role->bypass, 'Unprivileged school_app required');
    recoveryAssert(DB::selectOne('SELECT current_database() AS name')->name === $database, 'Database URL override rejected');
    recoveryAssert(in_array($argv[1] ?? '', ['provision', 'verify'], true), 'Invalid fixture mode');
    $scope = app(PostgresTenantScope::class);
    $scope->clear();

    if ($argv[1] === 'provision') {
        recoveryAssert(DB::table('tenants')->count() === 0 && DB::table('users')->count() === 0, 'Fixture requires a newly migrated empty database');
        Plan::query()->create([
            'code' => 'synthetic-recovery', 'name' => 'Synthetic Recovery Plan',
            'billing_intervals' => [], 'features' => [], 'limits' => [], 'is_active' => true,
        ]);
        $actor = User::query()->create([
            'name' => 'Synthetic Recovery Operator', 'email' => 'synthetic-recovery@example.test',
            'password' => 'not-used-in-test', 'platform_role' => 'platform_super_admin',
            'status' => 'active', 'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
        ]);
        foreach (['a', 'b'] as $suffix) {
            $created = app(ProvisionTenant::class)->handle($actor, recoveryPayload($suffix), 'synthetic-recovery-'.$suffix);
            recoveryAssert($created['replayed'] === false, 'Initial provisioning must create');
        }
        // Finish the native owner/setup/activation loop for one school while
        // retaining a second untouched onboarding school. Both stay learner-empty.
        $tenantId = (string) DB::table('tenants')->where('slug', 'synthetic-recovery-a')->value('id');
        $scope->activate($tenantId);
        app(TenantContext::class)->initialize(
            tenantId: $tenantId,
            institutionId: (string) DB::table('institutions')->value('id'),
            campusId: (string) DB::table('campuses')->value('id'),
        );
        $invitation = app(InviteFreshSchoolOwner::class)->handle($actor, $tenantId, [
            'invitation_key' => 'synthetic-recovery-owner', 'email' => 'synthetic-owner-a@example.test',
            'expires_at' => now()->addDay()->toIso8601String(),
        ]);
        app(ClaimFreshSchoolOwner::class)->handle($tenantId, [
            'invitation_id' => $invitation['invitation']->getKey(),
            'invitation_token' => $invitation['invitation_token'],
            'email' => 'synthetic-owner-a@example.test', 'name' => 'Synthetic Recovery Owner',
            'password' => 'Violet!Orbit-5729',
        ]);
        app(ConfigureFreshSchoolAcademics::class)->handle($actor, $tenantId, [
            'session' => ['code' => '2026-27', 'name' => 'Synthetic Academic Year',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30'],
            'program' => ['code' => 'PRIMARY', 'name' => 'Synthetic Primary'],
            'classes' => [['code' => 'G1', 'name' => 'Grade One',
                'sections' => [['code' => 'A', 'name' => 'Section A', 'capacity' => 30]]]],
        ]);
        app(VerifyFreshSchoolLaunchReadiness::class)->handle($actor, $tenantId);
        $request = app(RequestTenantActivation::class)->handle($actor, $tenantId, [
            'request_key' => 'synthetic-recovery-activation', 'readiness_checksum' => hash('sha256', 'server-derived'),
        ]);
        app(ApproveTenantActivation::class)->handle($actor, $request['request']->id, null, true);
        $scope->clear();
        app(TenantContext::class)->clear();
    }

    $actor = User::query()->where('email', 'synthetic-recovery@example.test')->sole();
    recoveryAssert(DB::table('tenants')->count() === 2, 'Exactly two synthetic schools required');
    $tenantIds = DB::table('tenants')->orderBy('slug')->pluck('id')->all();
    $tables = DB::select(<<<'SQL'
        SELECT c.relname AS name, c.relrowsecurity AS enabled, c.relforcerowsecurity AS forced,
            p.policyname, p.permissive, p.cmd, p.qual, p.with_check
        FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        LEFT JOIN pg_policies p ON p.schemaname = n.nspname AND p.tablename = c.relname
        WHERE n.nspname = 'public' AND c.relkind = 'r'
          AND EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped)
        ORDER BY c.relname, p.policyname
        SQL);
    $names = array_column($tables, 'name');
    recoveryAssert(count($names) > 0 && count(array_unique($names)) === count($names), 'Every tenant table must have exactly one policy');
    $expectedPolicy = "((tenant_id)::text=nullif(current_setting('app.tenant_id'::text,true),''::text))";
    foreach ($tables as $table) {
        recoveryAssert($table->enabled && $table->forced && $table->policyname === 'tenant_isolation'
            && $table->permissive === 'PERMISSIVE' && $table->cmd === 'ALL'
            && preg_replace('/\s+/', '', strtolower($table->qual ?? '')) === $expectedPolicy
            && preg_replace('/\s+/', '', strtolower($table->with_check ?? '')) === $expectedPolicy,
            'Tenant RLS definition changed: '.$table->name);
    }
    $observations = [];
    foreach (['a', 'b'] as $index => $suffix) {
        $tenantId = $tenantIds[$index];
        $scope->activate($tenantId);
        app(TenantContext::class)->initialize(tenantId: $tenantId);
        try {
            $evidence = FreshSchoolDatabase::evidence($tenantId);
            $onboarding = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)->sole();
            $step = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)->where('step_key', 'fresh_database')->sole();
            recoveryAssert(hash_equals($step->evidence_checksum, OnboardingEvidence::checksum($evidence)), 'Persisted empty-data evidence differs');
            $isolation = DB::table('tenant_onboarding_runs')->count() === 1
                && DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantIds[1 - $index])->count() === 0;
            $scopeRejection = recoveryRejected(fn () => FreshSchoolDatabase::evidence($tenantIds[1 - $index]));
            $legacyRejection = recoveryRejected(fn () => FreshSchoolDatabase::rejectLegacyImport($tenantId));
            $activationBlocked = recoveryRejected(fn () => app(RequestTenantActivation::class)->handle($actor, $tenantId, [
                'request_key' => 'synthetic-recovery-incomplete', 'readiness_checksum' => hash('sha256', 'incomplete'),
            ]));
            $rows = [];
            foreach ($names as $name) {
                $rows[$name] = recoveryTable($name);
            }
            recoveryAssert(DB::table('tenant_number_sequences')->count() === 2, 'Numbering configuration not restored');
            recoveryAssert(DB::table('institutions')->count() === 1 && DB::table('campuses')->count() === 1, 'Institution/campus configuration not restored');
        } finally {
            $scope->clear();
            app(TenantContext::class)->clear();
        }
        recoveryAssert(recoveryRejected(fn () => FreshSchoolDatabase::evidence($tenantId)), 'Unscoped zeroes must not prove emptiness');
        $replay = app(ProvisionTenant::class)->handle($actor, recoveryPayload($suffix), 'synthetic-recovery-'.$suffix);
        recoveryAssert($replay['replayed'] && $replay['tenant']->id === $tenantId, 'Provisioning replay must survive recovery');
        $observations[] = [
            'id' => $tenantId, 'mode' => $onboarding->data_setup_mode, 'status' => $replay['tenant']->status,
            'steps' => (int) $onboarding->completed_step_count, 'empty' => $evidence['record_counts'],
            'isolation' => $isolation, 'scope_rejection' => $scopeRejection,
            'legacy_rejection' => $legacyRejection, 'activation_blocked' => $activationBlocked,
            'replay' => $replay['replayed'], 'rows' => $rows,
        ];
    }
    // With no tenant scope, forced RLS must hide all tenant-owned rows.
    foreach ($names as $name) {
        recoveryAssert(DB::table($name)->count() === 0, 'Unscoped tenant rows disclosed');
    }
    $global = [];
    foreach (['tenants', 'plans', 'users', 'idempotency_keys', 'migrations'] as $name) {
        $global[$name] = recoveryTable($name);
    }
    echo json_encode([
        'synthetic_only' => true, 'role' => $role, 'tenants' => $observations,
        'tenant_tables' => $names, 'rls' => ['tables' => count($names), 'missing' => 0],
        'policy_sha256' => hash('sha256', json_encode($tables, JSON_THROW_ON_ERROR)), 'global' => $global,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
} finally {
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();
}
