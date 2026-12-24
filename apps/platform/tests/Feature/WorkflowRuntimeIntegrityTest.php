<?php

use App\Domain\Workflow\GovernedWorkflowOperations;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function workflowActor(array $context, string $role): User
{
    $actor = User::query()->create([
        'name' => ucfirst(str_replace('_', ' ', $role)),
        'email' => $role.'-'.Str::lower(Str::random(8)).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => $role,
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);

    activateTestTenantContext($context);

    return $actor;
}

function workflowActorHash(array $context, User $actor): string
{
    return hash('sha256', implode('|', [
        $context['tenant_id'],
        (string) $actor->getKey(),
        (string) $actor->email_verified_at?->getTimestamp(),
    ]));
}

function activeWorkflowDefinition(
    array $context,
    GovernedWorkflowOperations $operations,
    User $maker,
    User $approver,
    string $suffix,
): object {
    activateTestTenantContext($context);
    $staged = $operations->stageDefinition($maker, [
        'definition_key' => "workflow-definition-key-{$suffix}",
        'workflow_code' => "fees_approval_{$suffix}",
        'source_domain' => 'finance',
        'version' => 8,
        'step_count' => 3,
        'approval_quorum' => 2,
        'sla_minutes' => 120,
        'definition_checksum' => hash('sha256', "workflow-definition-{$suffix}"),
    ]);

    return $operations->approveDefinition($approver, (string) $staged['data']->id, [
        'approval_evidence_checksum' => hash('sha256', "workflow-definition-approval-{$suffix}"),
        'active_from' => now()->subMinute()->toIso8601String(),
    ]);
}

function openWorkflowTask(
    array $context,
    GovernedWorkflowOperations $operations,
    User $maker,
    object $definition,
    string $suffix,
): array {
    activateTestTenantContext($context);
    $input = [
        'task_key' => "workflow-task-key-{$suffix}",
        'definition_id' => (string) $definition->id,
        'source_domain' => 'finance',
        'source_type' => 'fee_adjustment',
        'source_reference_hash' => hash('sha256', "workflow-source-{$suffix}"),
        'subject_reference_hash' => hash('sha256', "workflow-subject-{$suffix}"),
        'title_code' => 'fee_adjustment_approval',
        'priority' => 'high',
        'payload_checksum' => hash('sha256', "workflow-payload-{$suffix}"),
        'assignment_key' => "workflow-assignment-key-{$suffix}",
        'role_key' => 'finance_manager',
        'assignee_reference_hash' => hash('sha256', "workflow-assignee-{$suffix}"),
        'sla_due_at' => now()->addHours(2)->toIso8601String(),
    ];

    return ['result' => $operations->openTask($maker, $input), 'input' => $input];
}

it('replays definition staging and approval without imposing contiguous version numbers', function (): void {
    $context = runtimeTenantContext('workflow-definition-replay');
    $maker = workflowActor($context, 'platform_super_admin');
    $approver = workflowActor($context, 'institution_owner');
    $operations = app(GovernedWorkflowOperations::class);
    $input = [
        'definition_key' => 'workflow-definition-replay-key',
        'workflow_code' => 'finance_adjustment_approval',
        'source_domain' => 'finance',
        'version' => 8,
        'step_count' => 3,
        'approval_quorum' => 2,
        'sla_minutes' => 120,
        'definition_checksum' => hash('sha256', 'workflow-definition-replay'),
    ];

    $staged = $operations->stageDefinition($maker, $input);
    $stageReplay = $operations->stageDefinition($maker, $input);
    $approvalInput = [
        'approval_evidence_checksum' => hash('sha256', 'workflow-definition-replay-approval'),
        'active_from' => now()->subMinute()->toIso8601String(),
    ];
    $approved = $operations->approveDefinition($approver, (string) $staged['data']->id, $approvalInput);
    $approvalReplay = $operations->approveDefinition($approver, (string) $staged['data']->id, $approvalInput);
    $stageReplayAfterApproval = $operations->stageDefinition($maker, $input);

    expect($staged['replayed'])->toBeFalse()
        ->and($stageReplay['replayed'])->toBeTrue()
        ->and($approved->status)->toBe('active')
        ->and($approvalReplay->status)->toBe('active')
        ->and($stageReplayAfterApproval['replayed'])->toBeTrue()
        ->and(DB::table('tenant_workflow_definitions')->count())->toBe(1)
        ->and(DB::table('tenant_workflow_audit_receipts')
            ->where('event_type', 'workflow.definition.approved')
            ->count())->toBe(1);

    expect(fn () => $operations->stageDefinition($maker, [
        ...$input,
        'step_count' => 4,
    ]))->toThrow(ValidationException::class);

    expect(fn () => $operations->stageDefinition($maker, [
        ...$input,
        'definition_key' => 'workflow-definition-collision-key',
    ]))->toThrow(ValidationException::class);
});

it('keeps task-open replay exact after state advances and rejects source identity reuse', function (): void {
    $context = runtimeTenantContext('workflow-task-replay');
    $maker = workflowActor($context, 'platform_super_admin');
    $approver = workflowActor($context, 'institution_owner');
    $operations = app(GovernedWorkflowOperations::class);
    $definition = activeWorkflowDefinition($context, $operations, $maker, $approver, 'task-replay');
    $opened = openWorkflowTask($context, $operations, $maker, $definition, 'task-replay');
    $taskId = (string) $opened['result']['data']->id;
    $exactReplay = $operations->openTask($maker, $opened['input']);

    $operations->decideTask($approver, $taskId, [
        'decision_key' => 'workflow-task-replay-decision-key',
        'expected_version' => 1,
        'outcome' => 'return',
        'reason_code' => 'needs_correction',
        'evidence_checksum' => hash('sha256', 'workflow-task-replay-decision'),
        'decided_at' => now()->toIso8601String(),
    ]);
    $replayAfterAdvance = $operations->openTask($maker, $opened['input']);

    expect($opened['result']['replayed'])->toBeFalse()
        ->and($exactReplay['replayed'])->toBeTrue()
        ->and($replayAfterAdvance['replayed'])->toBeTrue()
        ->and($replayAfterAdvance['data']->status)->toBe('returned')
        ->and((int) $replayAfterAdvance['data']->expected_version)->toBe(2)
        ->and(DB::table('tenant_workflow_tasks')->count())->toBe(1)
        ->and(DB::table('tenant_workflow_assignments')->count())->toBe(1);

    expect(fn () => $operations->openTask($maker, [
        ...$opened['input'],
        'role_key' => 'principal',
    ]))->toThrow(ValidationException::class);

    expect(fn () => $operations->openTask($maker, [
        ...$opened['input'],
        'task_key' => 'workflow-task-new-key-same-source',
        'assignment_key' => 'workflow-assignment-new-key-same-source',
    ]))->toThrow(ValidationException::class);
});

it('makes delegation and decision retries idempotent while preserving optimistic locking', function (): void {
    $context = runtimeTenantContext('workflow-delegation-decision');
    $maker = workflowActor($context, 'platform_super_admin');
    $approver = workflowActor($context, 'institution_owner');
    $operations = app(GovernedWorkflowOperations::class);
    $definition = activeWorkflowDefinition($context, $operations, $maker, $approver, 'delegation-decision');
    $opened = openWorkflowTask($context, $operations, $maker, $definition, 'delegation-decision');
    $taskId = (string) $opened['result']['data']->id;
    $delegationInput = [
        'delegation_key' => 'workflow-delegation-runtime-key',
        'expected_version' => 1,
        'requested_by_hash' => workflowActorHash($context, $maker),
        'delegate_reference_hash' => hash('sha256', 'workflow-delegate-runtime'),
        'scope_code' => 'finance.approval',
        'evidence_checksum' => hash('sha256', 'workflow-delegation-runtime-evidence'),
        'starts_at' => now()->toIso8601String(),
        'expires_at' => now()->addHour()->toIso8601String(),
    ];

    $delegated = $operations->delegateTask($approver, $taskId, $delegationInput);
    $delegationReplay = $operations->delegateTask($approver, $taskId, $delegationInput);

    expect($delegated->status)->toBe('delegated')
        ->and($delegationReplay->status)->toBe('delegated')
        ->and((int) $delegationReplay->expected_version)->toBe(2)
        ->and(DB::table('tenant_workflow_delegations')->count())->toBe(1)
        ->and(DB::table('tenant_workflow_audit_receipts')
            ->where('event_type', 'workflow.task.delegated')
            ->count())->toBe(1);

    expect(fn () => $operations->delegateTask($approver, $taskId, [
        ...$delegationInput,
        'expected_version' => 2,
    ]))->toThrow(ValidationException::class);

    $decisionInput = [
        'decision_key' => 'workflow-decision-runtime-key',
        'expected_version' => 2,
        'outcome' => 'approve',
        'reason_code' => 'approved_evidence',
        'evidence_checksum' => hash('sha256', 'workflow-decision-runtime-evidence'),
        'decided_at' => now()->toIso8601String(),
    ];
    $decision = $operations->decideTask($approver, $taskId, $decisionInput);
    $decisionReplay = $operations->decideTask($approver, $taskId, $decisionInput);

    expect($decision['replayed'])->toBeFalse()
        ->and($decisionReplay['replayed'])->toBeTrue()
        ->and(DB::table('tenant_workflow_decisions')->count())->toBe(1)
        ->and((int) DB::table('tenant_workflow_tasks')->where('id', $taskId)->value('expected_version'))->toBe(3);

    expect(fn () => $operations->decideTask($approver, $taskId, [
        ...$decisionInput,
        'outcome' => 'reject',
    ]))->toThrow(ValidationException::class);
});

it('keeps SLA escalation replay idempotent and evidence bound', function (): void {
    $context = runtimeTenantContext('workflow-escalation-replay');
    $maker = workflowActor($context, 'platform_super_admin');
    $approver = workflowActor($context, 'institution_owner');
    $worker = workflowActor($context, 'workflow_worker');
    $operations = app(GovernedWorkflowOperations::class);
    $definition = activeWorkflowDefinition($context, $operations, $maker, $approver, 'escalation-replay');
    $opened = openWorkflowTask($context, $operations, $maker, $definition, 'escalation-replay');
    $taskId = (string) $opened['result']['data']->id;

    DB::table('tenant_workflow_tasks')->where('id', $taskId)->update([
        'sla_due_at' => now()->subMinute(),
        'updated_at' => now(),
    ]);
    $input = [
        'escalation_key' => 'workflow-escalation-runtime-key',
        'level' => 1,
        'from_role_key' => 'finance_manager',
        'to_role_key' => 'institution_owner',
        'reason_code' => 'sla_expired',
        'evidence_checksum' => hash('sha256', 'workflow-escalation-runtime-evidence'),
    ];

    $first = $operations->escalateTask($worker, $taskId, $input);
    $replay = $operations->escalateTask($worker, $taskId, $input);

    expect((string) $replay->id)->toBe((string) $first->id)
        ->and(DB::table('tenant_workflow_escalations')->count())->toBe(1)
        ->and(DB::table('tenant_workflow_audit_receipts')
            ->where('event_type', 'workflow.task.escalated')
            ->count())->toBe(1);

    expect(fn () => $operations->escalateTask($worker, $taskId, [
        ...$input,
        'reason_code' => 'manual_override',
    ]))->toThrow(ValidationException::class);
});

it('makes approved task completion exactly replay safe', function (): void {
    $context = runtimeTenantContext('workflow-completion-replay');
    $maker = workflowActor($context, 'platform_super_admin');
    $approver = workflowActor($context, 'institution_owner');
    $worker = workflowActor($context, 'workflow_worker');
    $operations = app(GovernedWorkflowOperations::class);
    $definition = activeWorkflowDefinition($context, $operations, $maker, $approver, 'completion-replay');
    $opened = openWorkflowTask($context, $operations, $maker, $definition, 'completion-replay');
    $taskId = (string) $opened['result']['data']->id;
    $decisionEvidence = hash('sha256', 'workflow-completion-decision-evidence');

    $operations->decideTask($approver, $taskId, [
        'decision_key' => 'workflow-completion-decision-key',
        'expected_version' => 1,
        'outcome' => 'approve',
        'reason_code' => 'approved_evidence',
        'evidence_checksum' => $decisionEvidence,
        'decided_at' => now()->toIso8601String(),
    ]);

    $completedAt = now()->toIso8601String();
    $completionInput = [
        'decision_evidence_checksum' => $decisionEvidence,
        'source_outcome_checksum' => hash('sha256', 'workflow-completion-source-outcome'),
        'completed_at' => $completedAt,
    ];
    $completed = $operations->completeTask($worker, $taskId, $completionInput);
    $replay = $operations->completeTask($worker, $taskId, $completionInput);

    expect($completed->status)->toBe('completed')
        ->and($replay->status)->toBe('completed')
        ->and((int) $replay->expected_version)->toBe(3)
        ->and(DB::table('tenant_workflow_audit_receipts')
            ->where('event_type', 'workflow.task.completed')
            ->count())->toBe(1);

    expect(fn () => $operations->completeTask($worker, $taskId, [
        ...$completionInput,
        'source_outcome_checksum' => hash('sha256', 'changed-workflow-source-outcome'),
    ]))->toThrow(ValidationException::class);
});

it('keeps workflow rows invisible after the postgres tenant scope changes', function (): void {
    $tenantA = runtimeTenantContext('workflow-rls-a');
    $makerA = workflowActor($tenantA, 'platform_super_admin');
    $approverA = workflowActor($tenantA, 'institution_owner');
    $operations = app(GovernedWorkflowOperations::class);
    $definition = activeWorkflowDefinition($tenantA, $operations, $makerA, $approverA, 'rls-a');
    openWorkflowTask($tenantA, $operations, $makerA, $definition, 'rls-a');

    $tenantB = runtimeTenantContext('workflow-rls-b');
    activateTestTenantContext($tenantB);

    expect(DB::table('tenant_workflow_definitions')->count())->toBe(0)
        ->and(DB::table('tenant_workflow_tasks')->count())->toBe(0)
        ->and(DB::table('tenant_workflow_assignments')->count())->toBe(0)
        ->and(DB::table('tenant_workflow_audit_receipts')->count())->toBe(0);

    app(PostgresTenantScope::class)->clear();
});
