<?php

use App\Domain\DataQuality\GovernedDataQualityOperations;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function dataQualityActor(array $context, string $role, string $label): User
{
    if ($role === 'institution_admin') {
        /** @var User $actor */
        $actor = $context['actor'];
        $actor->forceFill(['platform_role' => $role])->save();

        return $actor->refresh();
    }

    return User::query()->create([
        'name' => ucfirst(str_replace('_', ' ', $label)),
        'email' => $label.'-'.substr(hash('sha256', $context['tenant_id']), 0, 10).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => $role,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
}

it('replays a completed remediation action exactly without advancing the plan twice', function (): void {
    $context = runtimeTenantContext('data-quality-remediation-replay');
    $manager = dataQualityActor($context, 'institution_admin', 'dq-manager');
    $approver = dataQualityActor($context, 'institution_owner', 'dq-approver');
    $worker = dataQualityActor($context, 'data_quality_worker', 'dq-worker');
    $operations = app(GovernedDataQualityOperations::class);

    $preview = hash('sha256', 'preview-v1');
    $rollback = hash('sha256', 'rollback-v1');
    $plan = $operations->createRemediationPlan($manager, [
        'plan_key' => 'runtime-remediation-replay-0001',
        'domain_code' => 'sis.students',
        'exception_count' => 2,
        'expected_action_count' => 1,
        'preview_checksum' => $preview,
        'rollback_checkpoint_checksum' => $rollback,
        'expires_at' => now()->addHour()->toISOString(),
    ]);

    $planId = (string) $plan['data']->id;
    $operations->approveRemediationPlan($approver, $planId, [
        'preview_checksum' => $preview,
        'rollback_checkpoint_checksum' => $rollback,
        'approval_evidence_checksum' => hash('sha256', 'approval-v1'),
    ]);

    $payload = [
        'sequence' => 1,
        'affected_row_count' => 2,
        'before_checksum' => hash('sha256', 'before-v1'),
        'after_checksum' => hash('sha256', 'after-v1'),
        'execution_receipt_checksum' => hash('sha256', 'execution-v1'),
        'executed_at' => now()->toISOString(),
    ];

    $first = $operations->recordRemediationAction($worker, $planId, $payload);
    expect($first['replayed'])->toBeFalse();
    expect(DB::table('tenant_data_remediation_plans')->where('id', $planId)->value('status'))->toBe('executed');

    $replay = $operations->recordRemediationAction($worker, $planId, $payload);
    expect($replay['replayed'])->toBeTrue()
        ->and((string) $replay['data']->id)->toBe((string) $first['data']->id)
        ->and(DB::table('tenant_data_remediation_actions')->where('plan_id', $planId)->count())->toBe(1)
        ->and(DB::table('tenant_data_quality_audit_receipts')
            ->where('event_code', 'data_quality.remediation.action_verified')
            ->where('aggregate_id', $first['data']->id)
            ->count())->toBe(1);
});

it('fails closed when an execution receipt is replayed with different evidence', function (): void {
    $context = runtimeTenantContext('data-quality-remediation-conflict');
    $manager = dataQualityActor($context, 'institution_admin', 'dq-manager-conflict');
    $approver = dataQualityActor($context, 'institution_owner', 'dq-approver-conflict');
    $worker = dataQualityActor($context, 'data_quality_worker', 'dq-worker-conflict');
    $operations = app(GovernedDataQualityOperations::class);

    $preview = hash('sha256', 'preview-conflict');
    $rollback = hash('sha256', 'rollback-conflict');
    $plan = $operations->createRemediationPlan($manager, [
        'plan_key' => 'runtime-remediation-conflict-0001',
        'domain_code' => 'finance.fees',
        'exception_count' => 1,
        'expected_action_count' => 1,
        'preview_checksum' => $preview,
        'rollback_checkpoint_checksum' => $rollback,
        'expires_at' => now()->addHour()->toISOString(),
    ]);
    $planId = (string) $plan['data']->id;
    $operations->approveRemediationPlan($approver, $planId, [
        'preview_checksum' => $preview,
        'rollback_checkpoint_checksum' => $rollback,
        'approval_evidence_checksum' => hash('sha256', 'approval-conflict'),
    ]);

    $receipt = hash('sha256', 'same-execution-receipt');
    $operations->recordRemediationAction($worker, $planId, [
        'sequence' => 1,
        'affected_row_count' => 1,
        'before_checksum' => hash('sha256', 'before-conflict'),
        'after_checksum' => hash('sha256', 'after-conflict'),
        'execution_receipt_checksum' => $receipt,
        'executed_at' => now()->toISOString(),
    ]);

    expect(fn () => $operations->recordRemediationAction($worker, $planId, [
        'sequence' => 1,
        'affected_row_count' => 2,
        'before_checksum' => hash('sha256', 'before-conflict'),
        'after_checksum' => hash('sha256', 'tampered-after'),
        'execution_receipt_checksum' => $receipt,
        'executed_at' => now()->toISOString(),
    ]))->toThrow(ValidationException::class, 'Remediation-action replay has conflicting execution evidence.');
});

it('enforces maker-checker approval and tenant RLS for remediation plans', function (): void {
    $tenantA = runtimeTenantContext('data-quality-tenant-a');
    $ownerA = dataQualityActor($tenantA, 'institution_owner', 'dq-owner-a');
    $operations = app(GovernedDataQualityOperations::class);
    $preview = hash('sha256', 'tenant-a-preview');
    $rollback = hash('sha256', 'tenant-a-rollback');

    $plan = $operations->createRemediationPlan($ownerA, [
        'plan_key' => 'runtime-remediation-tenant-a-0001',
        'domain_code' => 'sis.students',
        'exception_count' => 1,
        'expected_action_count' => 1,
        'preview_checksum' => $preview,
        'rollback_checkpoint_checksum' => $rollback,
        'expires_at' => now()->addHour()->toISOString(),
    ]);
    $planId = (string) $plan['data']->id;

    expect(fn () => $operations->approveRemediationPlan($ownerA, $planId, [
        'preview_checksum' => $preview,
        'rollback_checkpoint_checksum' => $rollback,
        'approval_evidence_checksum' => hash('sha256', 'self-approval'),
    ]))->toThrow(ValidationException::class, 'Remediation approval requires unexpired preview, rollback evidence and a separate actor.');

    runtimeTenantContext('data-quality-tenant-b');
    expect(DB::table('tenant_data_remediation_plans')->where('id', $planId)->exists())->toBeFalse();
});
