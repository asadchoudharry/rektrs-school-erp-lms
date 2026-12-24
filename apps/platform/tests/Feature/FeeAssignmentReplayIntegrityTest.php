<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\AssignFeePlan;
use App\Domain\Finance\Actions\BulkAssignFeePlan;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Support\FeeAssignmentIdentityLock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function feeAssignmentFixture(string $label): array
{
    $runtime = runtimeTenantContext('fee-assignment-'.$label);
    $sessionId = (string) Str::uuid7();

    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27-'.strtoupper($label),
        'name' => 'Fee Assignment Session '.$label,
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

    $householdId = (string) Str::uuid7();
    DB::table('households')->insert([
        'id' => $householdId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_number' => 'HH-'.strtoupper($label),
        'display_name' => 'Fee Assignment Household '.$label,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $accountId = (string) Str::uuid7();
    DB::table('family_accounts')->insert([
        'id' => $accountId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_id' => $householdId,
        'account_number' => 'FAM-'.strtoupper($label),
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $feePlanId = (string) Str::uuid7();
    DB::table('fee_plans')->insert([
        'id' => $feePlanId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $sessionId,
        'academic_class_id' => null,
        'name' => 'Published Tuition '.$label,
        'code' => 'TUITION-'.strtoupper($label),
        'currency' => 'PKR',
        'billing_frequency' => 'monthly',
        'status' => 'published',
        'version' => 3,
        'created_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
        'published_by' => $runtime['actor']->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [
        ...$runtime,
        'academic_session_id' => $sessionId,
        'household_id' => $householdId,
        'account' => FamilyAccount::query()->findOrFail($accountId),
        'fee_plan' => FeePlan::query()->findOrFail($feePlanId),
    ];
}

/** @param  array<string, mixed>  $runtime */
function feeAssignmentAdditionalAccount(array $runtime, string $suffix): FamilyAccount
{
    $householdId = (string) Str::uuid7();
    DB::table('households')->insert([
        'id' => $householdId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_number' => 'HH-'.strtoupper($suffix),
        'display_name' => 'Fee Assignment Household '.$suffix,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $accountId = (string) Str::uuid7();
    DB::table('family_accounts')->insert([
        'id' => $accountId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_id' => $householdId,
        'account_number' => 'FAM-'.strtoupper($suffix),
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return FamilyAccount::query()->findOrFail($accountId);
}

/** @param  array<string, mixed>  $input */
function feeAssignmentLegacyFingerprint(
    User $actor,
    FeePlan $plan,
    FamilyAccount $account,
    array $input,
): string {
    $context = app(TenantContext::class);
    $payload = [
        'tenant_id' => $context->tenantId(),
        'institution_id' => $context->institutionId(),
        'campus_id' => $context->campusId(),
        'academic_session_id' => $context->academicSessionId(),
        'actor_id' => (string) $actor->getKey(),
        'assignment_key_hash' => hash('sha256', trim((string) $input['assignment_key'])),
        'fee_plan_id' => (string) $plan->getKey(),
        'fee_plan_version' => (int) $plan->version,
        'fee_plan_institution_id' => (string) $plan->institution_id,
        'fee_plan_campus_id' => $plan->campus_id === null ? null : (string) $plan->campus_id,
        'fee_plan_session_id' => (string) $plan->academic_session_id,
        'fee_plan_academic_class_id' => $plan->academic_class_id === null ? null : (string) $plan->academic_class_id,
        'fee_plan_currency' => (string) $plan->currency,
        'billing_cycle' => (string) $plan->billing_frequency,
        'family_account_id' => (string) $account->getKey(),
        'family_account_institution_id' => (string) $account->institution_id,
        'family_account_household_id' => $account->household_id === null ? null : (string) $account->household_id,
        'family_account_currency' => (string) $account->currency,
        'student_id' => isset($input['student_id']) && $input['student_id'] !== ''
            ? (string) $input['student_id']
            : null,
        'assigned_on' => CarbonImmutable::parse((string) $input['assigned_on'])->toDateString(),
        'starts_on' => CarbonImmutable::parse((string) $input['starts_on'])->toDateString(),
        'ends_on' => isset($input['ends_on'])
            ? CarbonImmutable::parse((string) $input['ends_on'])->toDateString()
            : null,
        'next_due_on' => isset($input['next_due_on'])
            ? CarbonImmutable::parse((string) $input['next_due_on'])->toDateString()
            : null,
        'policy_reference' => isset($input['policy_reference'])
            && trim((string) $input['policy_reference']) !== ''
                ? trim((string) $input['policy_reference'])
                : null,
    ];
    ksort($payload, SORT_STRING);

    return hash(
        'sha256',
        json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    );
}

function feeAssignmentInput(string $key = 'fee-assignment-request-0001'): array
{
    return [
        'assignment_key' => $key,
        'assigned_on' => '2026-12-11',
        'starts_on' => '2027-01-01',
        'ends_on' => '2027-12-31',
        'next_due_on' => '2027-01-31',
        'policy_reference' => 'standard-school-fee-policy',
    ];
}

it('replays a fee assignment only for the exact original actor and payload', function (): void {
    $runtime = feeAssignmentFixture('exact-replay');
    $action = app(AssignFeePlan::class);
    $input = feeAssignmentInput();

    $first = $action->handle($runtime['actor'], $runtime['fee_plan'], $runtime['account'], $input);
    $replayed = $action->handle($runtime['actor'], $runtime['fee_plan'], $runtime['account'], $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['assignment']->getKey())->toBe($first['assignment']->getKey())
        ->and($first['assignment']->assigned_by)->toBe($runtime['actor']->getKey())
        ->and($first['assignment']->evidence['fee_plan_version'])->toBe(3)
        ->and($first['assignment']->evidence['request_fingerprint'])->toMatch('/^[a-f0-9]{64}$/')
        ->and(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('rejects assignment-key reuse when the payload or authenticated actor changes', function (): void {
    $runtime = feeAssignmentFixture('replay-drift');
    $action = app(AssignFeePlan::class);
    $input = feeAssignmentInput('fee-assignment-drift-0001');
    $created = $action->handle($runtime['actor'], $runtime['fee_plan'], $runtime['account'], $input);

    $changed = [...$input, 'starts_on' => '2027-02-01'];
    expect(fn () => $action->handle($runtime['actor'], $runtime['fee_plan'], $runtime['account'], $changed))
        ->toThrow(ValidationException::class, 'Fee assignment replay does not match the original actor or request.');

    $otherActor = User::query()->create([
        'name' => 'Independent Finance Operator',
        'email' => 'fee-assignment-operator-'.Str::lower((string) Str::uuid()).'@example.com',
        'password' => 'fixture-password-not-a-secret',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $otherActor->getKey(),
        'role_key' => 'finance_checker',
        'permissions' => json_encode(['finance.fee_assignments.manage'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => $action->handle($otherActor, $runtime['fee_plan'], $runtime['account'], $input))
        ->toThrow(ValidationException::class, 'Fee assignment replay does not match the original actor or request.');

    expect($created['assignment']->fresh()->getKey())->toBe($created['assignment']->getKey())
        ->and(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('fails closed when a legacy assignment key has no verifiable request fingerprint', function (): void {
    $runtime = feeAssignmentFixture('legacy-replay');
    $input = feeAssignmentInput('fee-assignment-legacy-0001');

    DB::table('fee_assignments')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $runtime['academic_session_id'],
        'fee_plan_id' => $runtime['fee_plan']->getKey(),
        'family_account_id' => $runtime['account']->getKey(),
        'student_id' => null,
        'assignment_key' => $input['assignment_key'],
        'billing_cycle' => 'monthly',
        'assigned_on' => $input['assigned_on'],
        'starts_on' => $input['starts_on'],
        'ends_on' => $input['ends_on'],
        'next_due_on' => $input['next_due_on'],
        'status' => 'active',
        'evidence' => json_encode(['fee_plan_version' => 3], JSON_THROW_ON_ERROR),
        'assigned_by' => $runtime['actor']->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    ))->toThrow(ValidationException::class, 'Fee assignment replay does not match the original actor or request.');

    expect(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('rejects plans and accounts outside the active institution and academic session', function (): void {
    $runtime = feeAssignmentFixture('scope-boundary');
    $otherInstitutionId = (string) Str::uuid7();
    DB::table('institutions')->insert([
        'id' => $otherInstitutionId,
        'tenant_id' => $runtime['tenant_id'],
        'name' => 'Other Institution',
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'locale' => 'en-PK',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $foreignHouseholdId = (string) Str::uuid7();
    DB::table('households')->insert([
        'id' => $foreignHouseholdId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $otherInstitutionId,
        'household_number' => 'HH-FOREIGN-INSTITUTION',
        'display_name' => 'Foreign Institution Household',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $foreignAccountId = (string) Str::uuid7();
    DB::table('family_accounts')->insert([
        'id' => $foreignAccountId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $otherInstitutionId,
        'household_id' => $foreignHouseholdId,
        'account_number' => 'FAM-FOREIGN-INSTITUTION',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $foreignAccount = FamilyAccount::query()->findOrFail($foreignAccountId);

    expect(fn () => app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $foreignAccount,
        feeAssignmentInput('fee-assignment-foreign-account-0001'),
    ))->toThrow(ValidationException::class, 'Family account is unavailable in the active institution.');

    $otherSessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $otherSessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2027-28-FOREIGN',
        'name' => 'Other Academic Session',
        'starts_on' => '2027-08-01',
        'ends_on' => '2028-06-30',
        'status' => 'active',
        'is_current' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $foreignPlanId = (string) Str::uuid7();
    DB::table('fee_plans')->insert([
        'id' => $foreignPlanId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $otherSessionId,
        'academic_class_id' => null,
        'name' => 'Other Session Plan',
        'code' => 'OTHER-SESSION-PLAN',
        'currency' => 'PKR',
        'billing_frequency' => 'monthly',
        'status' => 'published',
        'version' => 1,
        'created_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
        'published_by' => $runtime['actor']->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $foreignPlan = FeePlan::query()->findOrFail($foreignPlanId);

    expect(fn () => app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $foreignPlan,
        $runtime['account'],
        feeAssignmentInput('fee-assignment-foreign-session-0001'),
    ))->toThrow(ValidationException::class, 'Fee plan is unavailable in the active institution, campus and academic session.');

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('rejects a student who is not linked to the selected family household', function (): void {
    $runtime = feeAssignmentFixture('student-household');
    $otherHouseholdId = (string) Str::uuid7();
    DB::table('households')->insert([
        'id' => $otherHouseholdId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_number' => 'HH-OTHER-STUDENT',
        'display_name' => 'Other Student Household',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $studentId = (string) Str::uuid7();
    DB::table('students')->insert([
        'id' => $studentId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_id' => $otherHouseholdId,
        'student_number' => 'STU-OTHER-HOUSEHOLD',
        'given_name' => 'Synthetic',
        'family_name' => 'Student',
        'admitted_on' => '2026-09-01',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        [...feeAssignmentInput('fee-assignment-foreign-student-0001'), 'student_id' => $studentId],
    ))->toThrow(ValidationException::class, 'Student must belong to the selected family account in the active institution.');

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('serves the fee assignment endpoint with created and exact-replay HTTP statuses', function (): void {
    $runtime = feeAssignmentFixture('http-replay');
    $headers = [
        ...$runtime['headers'],
        'X-Academic-Session-ID' => $runtime['academic_session_id'],
    ];
    $url = '/api/v1/finance/fee-plans/'.$runtime['fee_plan']->getKey().'/assignments';
    $payload = [
        ...feeAssignmentInput('fee-assignment-http-replay-0001'),
        'family_account_id' => $runtime['account']->getKey(),
    ];

    $this->withHeaders($headers)->postJson($url, $payload)
        ->assertCreated()
        ->assertJsonPath('meta.replayed', false);

    $this->withHeaders($headers)->postJson($url, $payload)
        ->assertOk()
        ->assertJsonPath('meta.replayed', true);

    activateTestTenantContext($runtime);

    expect(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('requires a published plan and matching active family-account currency', function (): void {
    $runtime = feeAssignmentFixture('plan-currency');
    $action = app(AssignFeePlan::class);
    $input = feeAssignmentInput('fee-assignment-plan-currency-0001');

    DB::table('fee_plans')->where('id', $runtime['fee_plan']->getKey())->update(['status' => 'draft']);
    $draftPlan = FeePlan::query()->findOrFail($runtime['fee_plan']->getKey());

    expect(fn () => $action->handle($runtime['actor'], $draftPlan, $runtime['account'], $input))
        ->toThrow(ValidationException::class, 'Only a published fee plan may be assigned.');

    DB::table('fee_plans')->where('id', $runtime['fee_plan']->getKey())->update(['status' => 'published']);
    DB::table('family_accounts')->where('id', $runtime['account']->getKey())->update(['currency' => 'USD']);
    $usdAccount = FamilyAccount::query()->findOrFail($runtime['account']->getKey());

    expect(fn () => $action->handle($runtime['actor'], $runtime['fee_plan'], $usdAccount, $input))
        ->toThrow(ValidationException::class, 'Fee plan and family account currencies must match.');

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('bulk assigns selected family accounts atomically and replays every row exactly', function (): void {
    $runtime = feeAssignmentFixture('bulk-exact-replay');
    $secondAccount = feeAssignmentAdditionalAccount($runtime, 'bulk-second');
    $input = [
        'assignments' => [
            [...feeAssignmentInput('fee-assignment-bulk-row-0001'), 'family_account_id' => $runtime['account']->getKey()],
            [...feeAssignmentInput('fee-assignment-bulk-row-0002'), 'family_account_id' => $secondAccount->getKey()],
        ],
    ];
    $action = app(BulkAssignFeePlan::class);

    $first = $action->handle($runtime['actor'], $runtime['fee_plan'], $input);

    DB::table('fee_plans')
        ->where('id', $runtime['fee_plan']->getKey())
        ->update(['status' => 'draft', 'version' => 4]);
    DB::table('family_accounts')
        ->whereIn('id', [$runtime['account']->getKey(), $secondAccount->getKey()])
        ->update(['status' => 'inactive']);

    $replayed = $action->handle($runtime['actor'], $runtime['fee_plan'], $input);

    expect($first['created_count'])->toBe(2)
        ->and($first['replayed_count'])->toBe(0)
        ->and($replayed['created_count'])->toBe(0)
        ->and($replayed['replayed_count'])->toBe(2)
        ->and(count($first['assignments']))->toBe(2)
        ->and(collect($replayed['assignments'])->every(fn (array $row): bool => $row['replayed']))->toBeTrue()
        ->and(DB::table('fee_assignments')->count())->toBe(2)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(2);
});

it('rolls back every row when one selected family account fails scoped validation', function (): void {
    $runtime = feeAssignmentFixture('bulk-atomic-rollback');
    $otherInstitutionId = (string) Str::uuid7();
    DB::table('institutions')->insert([
        'id' => $otherInstitutionId,
        'tenant_id' => $runtime['tenant_id'],
        'name' => 'Other Bulk Institution',
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'locale' => 'en-PK',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $foreignAccountId = (string) Str::uuid7();
    DB::table('family_accounts')->insert([
        'id' => $foreignAccountId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $otherInstitutionId,
        'household_id' => null,
        'account_number' => 'FAM-BULK-FOREIGN',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $foreignAccount = FamilyAccount::query()->findOrFail($foreignAccountId);

    expect(fn () => app(BulkAssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        ['assignments' => [
            [...feeAssignmentInput('fee-assignment-bulk-valid-0001'), 'family_account_id' => $runtime['account']->getKey()],
            [...feeAssignmentInput('fee-assignment-bulk-invalid-0002'), 'family_account_id' => $foreignAccount->getKey()],
        ]],
    ))->toThrow(ValidationException::class, 'Family account is unavailable in the active institution.');

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('rejects duplicate family/student targets within one bulk assignment before writes', function (): void {
    $runtime = feeAssignmentFixture('bulk-duplicate-target');
    $accountId = $runtime['account']->getKey();

    expect(fn () => app(BulkAssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        ['assignments' => [
            [...feeAssignmentInput('fee-assignment-bulk-duplicate-0001'), 'family_account_id' => $accountId],
            [...feeAssignmentInput('fee-assignment-bulk-duplicate-0002'), 'family_account_id' => $accountId],
        ]],
    ))->toThrow(ValidationException::class, 'A family/student target may appear only once in a fee-assignment batch.');

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('serializes overlapping assignment identities across independent PostgreSQL sessions', function (): void {
    $connectionConfig = config('database.connections.pgsql');
    config([
        'database.connections.pgsql_fee_lock_a' => $connectionConfig,
        'database.connections.pgsql_fee_lock_b' => $connectionConfig,
    ]);
    DB::purge('pgsql_fee_lock_a');
    DB::purge('pgsql_fee_lock_b');

    $a = DB::connection('pgsql_fee_lock_a');
    $b = DB::connection('pgsql_fee_lock_b');
    $tenantId = (string) Str::uuid7();
    $key = 'fee-assignment-concurrent-key-0001';
    $keyHash = hash('sha256', $key);
    $lockValue = "fee-assignment:{$tenantId}:{$keyHash}";

    try {
        $a->beginTransaction();
        $b->beginTransaction();
        app(FeeAssignmentIdentityLock::class)->lockHashes($tenantId, [$keyHash], $a);

        $blocked = $b->selectOne(
            'SELECT CASE WHEN pg_try_advisory_xact_lock(hashtextextended(?, 0)) THEN 1 ELSE 0 END AS acquired',
            [$lockValue],
        );
        expect((int) $blocked->acquired)->toBe(0);

        $a->commit();
        $available = $b->selectOne(
            'SELECT CASE WHEN pg_try_advisory_xact_lock(hashtextextended(?, 0)) THEN 1 ELSE 0 END AS acquired',
            [$lockValue],
        );
        expect((int) $available->acquired)->toBe(1);
    } finally {
        if ($a->transactionLevel() > 0) {
            $a->rollBack();
        }
        if ($b->transactionLevel() > 0) {
            $b->rollBack();
        }
        DB::purge('pgsql_fee_lock_a');
        DB::purge('pgsql_fee_lock_b');
    }
});

it('serves bulk fee assignments with created and exact-replay HTTP results', function (): void {
    $runtime = feeAssignmentFixture('bulk-http');
    $secondAccount = feeAssignmentAdditionalAccount($runtime, 'bulk-http-second');
    $headers = [
        ...$runtime['headers'],
        'X-Academic-Session-ID' => $runtime['academic_session_id'],
    ];
    $url = '/api/v1/finance/fee-plans/'.$runtime['fee_plan']->getKey().'/bulk-assignments';
    $payload = ['assignments' => [
        [...feeAssignmentInput('fee-assignment-bulk-http-0001'), 'family_account_id' => $runtime['account']->getKey()],
        [...feeAssignmentInput('fee-assignment-bulk-http-0002'), 'family_account_id' => $secondAccount->getKey()],
    ]];

    $this->withHeaders($headers)->postJson($url, $payload)
        ->assertCreated()
        ->assertJsonPath('meta.created_count', 2)
        ->assertJsonPath('meta.replayed_count', 0);

    $this->withHeaders($headers)->postJson($url, $payload)
        ->assertOk()
        ->assertJsonPath('meta.created_count', 0)
        ->assertJsonPath('meta.replayed_count', 2);

    activateTestTenantContext($runtime);

    expect(DB::table('fee_assignments')->count())->toBe(2)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(2);
});

it('replays a committed request after its plan and family-account state changes', function (): void {
    $runtime = feeAssignmentFixture('stable-intent-replay');
    $input = feeAssignmentInput('fee-assignment-stable-intent-0001');
    $action = app(AssignFeePlan::class);

    $created = $action->handle($runtime['actor'], $runtime['fee_plan'], $runtime['account'], $input);
    expect($created['assignment']->evidence['request_fingerprint_version'])->toBe(2);

    DB::table('fee_plans')
        ->where('id', $runtime['fee_plan']->getKey())
        ->update(['status' => 'draft', 'version' => 4, 'currency' => 'USD']);
    DB::table('family_accounts')
        ->where('id', $runtime['account']->getKey())
        ->update(['status' => 'inactive', 'currency' => 'USD']);

    $changedPlan = FeePlan::query()->findOrFail($runtime['fee_plan']->getKey());
    $changedAccount = FamilyAccount::query()->findOrFail($runtime['account']->getKey());
    $replayed = $action->handle($runtime['actor'], $changedPlan, $changedAccount, $input);

    expect($replayed['replayed'])->toBeTrue()
        ->and($replayed['assignment']->getKey())->toBe($created['assignment']->getKey())
        ->and($replayed['assignment']->evidence['fee_plan_version'])->toBe(3)
        ->and(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('continues to verify exact replay fingerprints written before fingerprint versioning', function (): void {
    $runtime = feeAssignmentFixture('legacy-versioned-replay');
    $input = feeAssignmentInput('fee-assignment-legacy-version-0001');
    $created = app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    );

    $evidence = $created['assignment']->evidence;
    unset($evidence['request_fingerprint_version']);
    $evidence['request_fingerprint'] = feeAssignmentLegacyFingerprint(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    );
    DB::table('fee_assignments')
        ->where('id', $created['assignment']->getKey())
        ->update(['evidence' => json_encode($evidence, JSON_THROW_ON_ERROR)]);

    $auditEvent = DB::table('audit_events')
        ->where('aggregate_id', $created['assignment']->getKey())
        ->where('action', 'finance.fee_plan.assigned')
        ->first();
    $auditMetadata = json_decode((string) $auditEvent->metadata, true, flags: JSON_THROW_ON_ERROR);
    unset($auditMetadata['request_fingerprint_version']);
    $auditMetadata['request_fingerprint'] = $evidence['request_fingerprint'];
    DB::table('audit_events')
        ->where('id', $auditEvent->id)
        ->update(['metadata' => json_encode($auditMetadata, JSON_THROW_ON_ERROR)]);

    $replayed = app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    );

    expect($replayed['replayed'])->toBeTrue()
        ->and($replayed['assignment']->getKey())->toBe($created['assignment']->getKey())
        ->and(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('keeps the same assignment key isolated between different tenants', function (): void {
    $key = 'fee-assignment-cross-tenant-0001';
    $first = feeAssignmentFixture('cross-tenant-first');
    $firstResult = app(AssignFeePlan::class)->handle(
        $first['actor'],
        $first['fee_plan'],
        $first['account'],
        feeAssignmentInput($key),
    );

    $second = feeAssignmentFixture('cross-tenant-second');
    $secondResult = app(AssignFeePlan::class)->handle(
        $second['actor'],
        $second['fee_plan'],
        $second['account'],
        feeAssignmentInput($key),
    );

    expect($first['tenant_id'])->not->toBe($second['tenant_id'])
        ->and($firstResult['replayed'])->toBeFalse()
        ->and($secondResult['replayed'])->toBeFalse()
        ->and($firstResult['assignment']->getKey())->not->toBe($secondResult['assignment']->getKey())
        ->and(DB::table('fee_assignments')->where('assignment_key', $key)->count())->toBe(1);
});

it('returns per-row replay outcomes when a batch mixes committed and new assignments', function (): void {
    $runtime = feeAssignmentFixture('bulk-mixed-replay');
    $secondAccount = feeAssignmentAdditionalAccount($runtime, 'bulk-mixed-second');
    $firstInput = [
        ...feeAssignmentInput('fee-assignment-bulk-mixed-first-0001'),
        'family_account_id' => $runtime['account']->getKey(),
    ];
    app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $firstInput,
    );

    $result = app(BulkAssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        ['assignments' => [
            $firstInput,
            [
                ...feeAssignmentInput('fee-assignment-bulk-mixed-second-0002'),
                'family_account_id' => $secondAccount->getKey(),
            ],
        ]],
    );

    expect($result['created_count'])->toBe(1)
        ->and($result['replayed_count'])->toBe(1)
        ->and($result['assignments'][0]['replayed'])->toBeTrue()
        ->and($result['assignments'][1]['replayed'])->toBeFalse()
        ->and(DB::table('fee_assignments')->count())->toBe(2)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(2);
});

it('fails closed when a replay record declares an unknown fingerprint version', function (): void {
    $runtime = feeAssignmentFixture('unknown-fingerprint-version');
    $input = feeAssignmentInput('fee-assignment-unknown-version-0001');
    $created = app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    );

    $evidence = $created['assignment']->evidence;
    $evidence['request_fingerprint_version'] = 99;
    DB::table('fee_assignments')
        ->where('id', $created['assignment']->getKey())
        ->update(['evidence' => json_encode($evidence, JSON_THROW_ON_ERROR)]);

    expect(fn () => app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    ))->toThrow(
        ValidationException::class,
        'Fee assignment replay does not match the original actor or request.',
    );

    expect(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('does not replay an assignment key for a different family account', function (): void {
    $runtime = feeAssignmentFixture('different-account-replay');
    $otherAccount = feeAssignmentAdditionalAccount($runtime, 'different-account-target');
    $input = feeAssignmentInput('fee-assignment-different-account-0001');
    $action = app(AssignFeePlan::class);

    $created = $action->handle($runtime['actor'], $runtime['fee_plan'], $runtime['account'], $input);

    expect(fn () => $action->handle($runtime['actor'], $runtime['fee_plan'], $otherAccount, $input))
        ->toThrow(
            ValidationException::class,
            'Fee assignment replay does not match the original actor or request.',
        );

    expect($created['replayed'])->toBeFalse()
        ->and(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('canonicalizes surrounding whitespace in an assignment key for exact replay', function (): void {
    $runtime = feeAssignmentFixture('trimmed-key-replay');
    $action = app(AssignFeePlan::class);
    $withWhitespace = feeAssignmentInput('  fee-assignment-trimmed-key-0001  ');
    $canonical = feeAssignmentInput('fee-assignment-trimmed-key-0001');

    $created = $action->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $withWhitespace,
    );
    $replayed = $action->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $canonical,
    );

    expect($created['assignment']->assignment_key)->toBe('fee-assignment-trimmed-key-0001')
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['assignment']->getKey())->toBe($created['assignment']->getKey())
        ->and(DB::table('fee_assignments')->count())->toBe(1);
});

it('rejects duplicate canonical assignment keys in a bulk batch before writes', function (): void {
    $runtime = feeAssignmentFixture('bulk-canonical-key-duplicate');
    $secondAccount = feeAssignmentAdditionalAccount($runtime, 'bulk-canonical-key-second');
    $canonicalKey = 'fee-assignment-bulk-canonical-0001';

    expect(fn () => app(BulkAssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        ['assignments' => [
            [
                ...feeAssignmentInput('  '.$canonicalKey.'  '),
                'family_account_id' => $runtime['account']->getKey(),
            ],
            [
                ...feeAssignmentInput($canonicalKey),
                'family_account_id' => $secondAccount->getKey(),
            ],
        ]],
    ))->toThrow(
        ValidationException::class,
        'Every row must have a distinct assignment key.',
    );

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('rejects a bulk assignment batch above one hundred rows before locking or writing', function (): void {
    $runtime = feeAssignmentFixture('bulk-over-limit');
    $row = [
        ...feeAssignmentInput('fee-assignment-bulk-over-limit-0001'),
        'family_account_id' => $runtime['account']->getKey(),
    ];

    expect(fn () => app(BulkAssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        ['assignments' => array_fill(0, 101, $row)],
    ))->toThrow(
        ValidationException::class,
        'Select between 1 and 100 students or family accounts for one fee-assignment batch.',
    );

    expect(DB::table('fee_assignments')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(0);
});

it('records the fingerprint version in the immutable assignment audit event', function (): void {
    $runtime = feeAssignmentFixture('fingerprint-audit-version');
    $created = app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        feeAssignmentInput('fee-assignment-audit-version-0001'),
    );

    $event = DB::table('audit_events')
        ->where('aggregate_id', $created['assignment']->getKey())
        ->where('action', 'finance.fee_plan.assigned')
        ->first();
    $metadata = json_decode((string) $event->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect($metadata['request_fingerprint_version'])->toBe(2)
        ->and($metadata['assignment_key_hash'])->toMatch('/^[a-f0-9]{64}$/')
        ->and($metadata['request_fingerprint'])->toMatch('/^[a-f0-9]{64}$/')
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});

it('fails closed when immutable assignment audit fingerprint evidence does not match', function (): void {
    $runtime = feeAssignmentFixture('audit-fingerprint-drift');
    $input = feeAssignmentInput('fee-assignment-audit-fingerprint-drift-0001');
    $created = app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    );

    $event = DB::table('audit_events')
        ->where('aggregate_id', $created['assignment']->getKey())
        ->where('action', 'finance.fee_plan.assigned')
        ->first();
    $metadata = json_decode((string) $event->metadata, true, flags: JSON_THROW_ON_ERROR);
    $metadata['request_fingerprint'] = hash('sha256', 'tampered-audit-evidence');
    DB::table('audit_events')
        ->where('id', $event->id)
        ->update(['metadata' => json_encode($metadata, JSON_THROW_ON_ERROR)]);

    expect(fn () => app(AssignFeePlan::class)->handle(
        $runtime['actor'],
        $runtime['fee_plan'],
        $runtime['account'],
        $input,
    ))->toThrow(
        ValidationException::class,
        'Fee assignment replay does not match the original actor or request.',
    );

    expect(DB::table('fee_assignments')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.assigned')->count())->toBe(1);
});
