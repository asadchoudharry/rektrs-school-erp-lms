<?php

namespace App\Domain\Workflow;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedWorkflowOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function stageDefinition(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('workflows.definitions.manage');

        return DB::transaction(function () use ($actor, $input): array {
            if ($input['approval_quorum'] > $input['step_count']) {
                throw ValidationException::withMessages([
                    'approval_quorum' => 'Approval quorum cannot exceed the workflow step count.',
                ]);
            }

            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['definition_key']);
            $actorHash = $this->actorHash($actor);
            $this->advisoryLock("workflow-definition-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('definition_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $replayMatches = $existing->workflow_code === $input['workflow_code']
                    && $existing->source_domain === $input['source_domain']
                    && (int) $existing->version === (int) $input['version']
                    && (int) $existing->step_count === (int) $input['step_count']
                    && (int) $existing->approval_quorum === (int) $input['approval_quorum']
                    && (int) $existing->sla_minutes === (int) $input['sla_minutes']
                    && hash_equals($existing->definition_checksum, $input['definition_checksum'])
                    && hash_equals($existing->requested_by_hash, $actorHash)
                    && $this->receiptEvidenceMatches(
                        'workflow.definition.staged',
                        'workflow_definition',
                        (string) $existing->id,
                        $actorHash,
                        $input['definition_checksum'],
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'definition_key' => 'Workflow definition replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $this->advisoryLock("workflow-definition-version:{$tenantId}:{$input['workflow_code']}:{$input['version']}");
            $versionCollision = DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('workflow_code', $input['workflow_code'])
                ->where('version', $input['version'])
                ->lockForUpdate()
                ->first();
            if ($versionCollision) {
                throw ValidationException::withMessages([
                    'version' => 'Workflow definition version already belongs to a different replay identity.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_workflow_definitions')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'definition_key_hash' => $keyHash,
                'workflow_code' => $input['workflow_code'],
                'source_domain' => $input['source_domain'],
                'version' => $input['version'],
                'step_count' => $input['step_count'],
                'approval_quorum' => $input['approval_quorum'],
                'sla_minutes' => $input['sla_minutes'],
                'definition_checksum' => $input['definition_checksum'],
                'requested_by_hash' => $actorHash,
                'status' => 'pending_approval',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'workflow.definition.staged', 'workflow_definition', $id, $input['definition_checksum']);

            return [
                'data' => DB::table('tenant_workflow_definitions')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function approveDefinition(User $actor, string $definitionId, array $input): object
    {
        Gate::forUser($actor)->authorize('workflows.definitions.approve');

        return DB::transaction(function () use ($actor, $definitionId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $this->advisoryLock("workflow-definition-approval:{$tenantId}:{$definitionId}");
            $definition = DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('id', $definitionId)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($definition->status, ['active', 'superseded'], true)) {
                if (is_string($definition->approved_by_hash)
                    && hash_equals($definition->approved_by_hash, $actorHash)
                    && $this->sameInstant($definition->active_from, $input['active_from'])
                    && $this->receiptEvidenceMatches(
                        'workflow.definition.approved',
                        'workflow_definition',
                        $definitionId,
                        $actorHash,
                        $input['approval_evidence_checksum'],
                    )) {
                    return $definition;
                }

                throw ValidationException::withMessages([
                    'definition' => 'Definition approval replay has conflicting actor or activation evidence.',
                ]);
            }

            if ($definition->status !== 'pending_approval'
                || hash_equals($definition->requested_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'definition' => 'Definition activation requires pending evidence and a different authorized approver.',
                ]);
            }

            $this->advisoryLock("workflow-definition-active:{$tenantId}:{$definition->workflow_code}");
            DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('workflow_code', $definition->workflow_code)
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('id', $definitionId)
                ->update([
                    'approved_by_hash' => $actorHash,
                    'status' => 'active',
                    'active_from' => $input['active_from'],
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, 'workflow.definition.approved', 'workflow_definition', $definitionId, $input['approval_evidence_checksum']);

            return DB::table('tenant_workflow_definitions')->where('id', $definitionId)->first();
        }, attempts: 3);
    }

    public function inbox(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('workflows.tasks.read');

        $query = DB::table('tenant_workflow_tasks')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 ELSE 4 END")
            ->orderBy('sla_due_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['source_domain'])) {
            $query->where('source_domain', $filters['source_domain']);
        }
        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function openTask(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('workflows.tasks.create');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['task_key']);
            $assignmentKeyHash = $this->hash($input['assignment_key']);
            $actorHash = $this->actorHash($actor);
            $this->advisoryLock("workflow-task-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('task_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $assignment = DB::table('tenant_workflow_assignments')
                    ->where('tenant_id', $tenantId)
                    ->where('task_id', $existing->id)
                    ->where('sequence', 1)
                    ->lockForUpdate()
                    ->first();
                $replayMatches = (string) $existing->definition_id === (string) $input['definition_id']
                    && $existing->source_domain === $input['source_domain']
                    && $existing->source_type === $input['source_type']
                    && hash_equals($existing->source_reference_hash, $input['source_reference_hash'])
                    && hash_equals($existing->subject_reference_hash, $input['subject_reference_hash'])
                    && $existing->title_code === $input['title_code']
                    && $existing->priority === $input['priority']
                    && hash_equals($existing->payload_checksum, $input['payload_checksum'])
                    && hash_equals($existing->requested_by_hash, $actorHash)
                    && $this->sameInstant($existing->sla_due_at, $input['sla_due_at'])
                    && $assignment !== null
                    && hash_equals((string) $assignment->assignment_key_hash, $assignmentKeyHash)
                    && $assignment->role_key === $input['role_key']
                    && $this->nullableStringMatches($assignment->assignee_reference_hash, $input['assignee_reference_hash'] ?? null)
                    && hash_equals($assignment->assigned_by_hash, $actorHash)
                    && $this->sameInstant($assignment->expires_at, $input['sla_due_at'])
                    && $this->receiptEvidenceMatches(
                        'workflow.task.opened',
                        'workflow_task',
                        (string) $existing->id,
                        $actorHash,
                        $input['payload_checksum'],
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages(['task_key' => 'Task replay has conflicting source evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $sourceIdentity = implode(':', [
                $input['source_domain'],
                $input['source_type'],
                $input['source_reference_hash'],
            ]);
            $this->advisoryLock("workflow-task-source:{$tenantId}:{$sourceIdentity}");
            if (DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('source_domain', $input['source_domain'])
                ->where('source_type', $input['source_type'])
                ->where('source_reference_hash', $input['source_reference_hash'])
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages(['task_key' => 'Task replay has conflicting source evidence.']);
            }

            $this->advisoryLock("workflow-assignment-key:{$tenantId}:{$assignmentKeyHash}");
            if (DB::table('tenant_workflow_assignments')
                ->where('tenant_id', $tenantId)
                ->where('assignment_key_hash', $assignmentKeyHash)
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages(['assignment_key' => 'Assignment replay identity already belongs to another task.']);
            }

            $definition = DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('id', $input['definition_id'])
                ->lockForUpdate()
                ->firstOrFail();
            if ($definition->status !== 'active'
                || $definition->source_domain !== $input['source_domain']
                || ($definition->active_from && Carbon::parse($definition->active_from)->isFuture())) {
                throw ValidationException::withMessages([
                    'definition_id' => 'A task requires an active definition from the same source domain.',
                ]);
            }
            if (Carbon::parse($input['sla_due_at'])->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages(['sla_due_at' => 'Task SLA must expire in the future.']);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_workflow_tasks')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'definition_id' => $input['definition_id'],
                'task_key_hash' => $keyHash,
                'source_domain' => $input['source_domain'],
                'source_type' => $input['source_type'],
                'source_reference_hash' => $input['source_reference_hash'],
                'subject_reference_hash' => $input['subject_reference_hash'],
                'title_code' => $input['title_code'],
                'priority' => $input['priority'],
                'current_step' => 1,
                'expected_version' => 1,
                'status' => 'pending',
                'requested_by_hash' => $actorHash,
                'payload_checksum' => $input['payload_checksum'],
                'sla_due_at' => $input['sla_due_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_workflow_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'task_id' => $id,
                'assignment_key_hash' => $assignmentKeyHash,
                'role_key' => $input['role_key'],
                'assignee_reference_hash' => $input['assignee_reference_hash'] ?? null,
                'sequence' => 1,
                'status' => 'active',
                'assigned_by_hash' => $actorHash,
                'starts_at' => now(),
                'expires_at' => $input['sla_due_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'workflow.task.opened', 'workflow_task', $id, $input['payload_checksum']);

            return ['data' => DB::table('tenant_workflow_tasks')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function delegateTask(User $actor, string $taskId, array $input): object
    {
        Gate::forUser($actor)->authorize('workflows.tasks.delegate');

        return DB::transaction(function () use ($actor, $taskId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['delegation_key']);
            $delegationEvidence = $this->delegationEvidenceChecksum($taskId, $input);
            $this->advisoryLock("workflow-delegation-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_workflow_delegations')
                ->where('tenant_id', $tenantId)
                ->where('delegation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (string) $existing->task_id === $taskId
                    && hash_equals($existing->requested_by_hash, $input['requested_by_hash'])
                    && hash_equals($existing->approved_by_hash, $actorHash)
                    && hash_equals($existing->delegate_reference_hash, $input['delegate_reference_hash'])
                    && $existing->scope_code === $input['scope_code']
                    && hash_equals($existing->evidence_checksum, $input['evidence_checksum'])
                    && $this->sameInstant($existing->starts_at, $input['starts_at'])
                    && $this->sameInstant($existing->expires_at, $input['expires_at'])
                    && $this->receiptEvidenceMatches(
                        'workflow.task.delegated',
                        'workflow_task',
                        $taskId,
                        $actorHash,
                        $delegationEvidence,
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'delegation' => 'Delegation replay has conflicting task, actor, scope or lifecycle evidence.',
                    ]);
                }

                return DB::table('tenant_workflow_tasks')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $taskId)
                    ->firstOrFail();
            }

            $this->advisoryLock("workflow-task-write:{$tenantId}:{$taskId}");
            $task = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->lockForUpdate()
                ->firstOrFail();
            $startsAt = Carbon::parse($input['starts_at']);
            $expiresAt = Carbon::parse($input['expires_at']);

            if (in_array($task->status, ['completed', 'rejected'], true)
                || (int) $task->expected_version !== $input['expected_version']
                || hash_equals($input['requested_by_hash'], $actorHash)
                || hash_equals($input['requested_by_hash'], $input['delegate_reference_hash'])
                || $expiresAt->lessThanOrEqualTo($startsAt)
                || $expiresAt->greaterThan(Carbon::parse($task->sla_due_at))) {
                throw ValidationException::withMessages([
                    'delegation' => 'Delegation requires a current task version, a different approver/delegate and a bounded active window.',
                ]);
            }

            DB::table('tenant_workflow_delegations')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'task_id' => $taskId,
                'delegation_key_hash' => $keyHash,
                'requested_by_hash' => $input['requested_by_hash'],
                'approved_by_hash' => $actorHash,
                'delegate_reference_hash' => $input['delegate_reference_hash'],
                'scope_code' => $input['scope_code'],
                'evidence_checksum' => $input['evidence_checksum'],
                'starts_at' => $input['starts_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->update([
                    'expected_version' => ((int) $task->expected_version) + 1,
                    'status' => 'delegated',
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, 'workflow.task.delegated', 'workflow_task', $taskId, $delegationEvidence);

            return DB::table('tenant_workflow_tasks')->where('id', $taskId)->first();
        }, attempts: 3);
    }

    public function decideTask(User $actor, string $taskId, array $input): array
    {
        Gate::forUser($actor)->authorize('workflows.tasks.decide');

        return DB::transaction(function () use ($actor, $taskId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['decision_key']);
            $status = match ($input['outcome']) {
                'approve' => 'approved',
                'reject' => 'rejected',
                default => 'returned',
            };
            $this->advisoryLock("workflow-decision-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_workflow_decisions')
                ->where('tenant_id', $tenantId)
                ->where('decision_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $replayMatches = (string) $existing->task_id === $taskId
                    && (int) $existing->expected_version === (int) $input['expected_version']
                    && $existing->outcome === $input['outcome']
                    && $existing->reason_code === $input['reason_code']
                    && hash_equals($existing->evidence_checksum, $input['evidence_checksum'])
                    && hash_equals($existing->decided_by_hash, $actorHash)
                    && $this->sameInstant($existing->decided_at, $input['decided_at'])
                    && $this->receiptEvidenceMatches(
                        "workflow.task.{$status}",
                        'workflow_task',
                        $taskId,
                        $actorHash,
                        $input['evidence_checksum'],
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages(['decision_key' => 'Decision replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $this->advisoryLock("workflow-task-write:{$tenantId}:{$taskId}");
            $task = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->lockForUpdate()
                ->firstOrFail();
            if (! in_array($task->status, ['pending', 'delegated', 'returned'], true)
                || (int) $task->expected_version !== $input['expected_version']) {
                throw ValidationException::withMessages([
                    'expected_version' => 'Stale task decisions fail closed and must be refreshed before retry.',
                ]);
            }
            if (hash_equals($task->requested_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'decision' => 'Task request and approval require different actors.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_workflow_decisions')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'task_id' => $taskId,
                'decision_key_hash' => $keyHash,
                'expected_version' => $input['expected_version'],
                'outcome' => $input['outcome'],
                'reason_code' => $input['reason_code'],
                'evidence_checksum' => $input['evidence_checksum'],
                'decided_by_hash' => $actorHash,
                'decided_at' => $input['decided_at'],
                'created_at' => now(),
            ]);

            DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->update([
                    'status' => $status,
                    'expected_version' => ((int) $task->expected_version) + 1,
                    'resolved_at' => $status === 'rejected' ? $input['decided_at'] : null,
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, "workflow.task.{$status}", 'workflow_task', $taskId, $input['evidence_checksum']);

            return ['data' => DB::table('tenant_workflow_decisions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function escalateTask(User $actor, string $taskId, array $input): object
    {
        Gate::forUser($actor)->authorize('workflows.tasks.escalate');

        return DB::transaction(function () use ($actor, $taskId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['escalation_key']);
            $this->advisoryLock("workflow-escalation-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_workflow_escalations')
                ->where('tenant_id', $tenantId)
                ->where('escalation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (string) $existing->task_id === $taskId
                    && (int) $existing->level === (int) $input['level']
                    && $existing->from_role_key === $input['from_role_key']
                    && $existing->to_role_key === $input['to_role_key']
                    && $existing->reason_code === $input['reason_code']
                    && hash_equals($existing->evidence_checksum, $input['evidence_checksum'])
                    && $this->receiptEvidenceMatches(
                        'workflow.task.escalated',
                        'workflow_task',
                        $taskId,
                        $actorHash,
                        $input['evidence_checksum'],
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'escalation' => 'Escalation replay has conflicting task, level, actor or evidence.',
                    ]);
                }

                return $existing;
            }

            $this->advisoryLock("workflow-task-write:{$tenantId}:{$taskId}");
            $task = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->lockForUpdate()
                ->firstOrFail();
            $expectedLevel = ((int) DB::table('tenant_workflow_escalations')
                ->where('tenant_id', $tenantId)
                ->where('task_id', $taskId)
                ->max('level')) + 1;
            if (in_array($task->status, ['completed', 'rejected'], true)
                || now()->lessThan(Carbon::parse($task->sla_due_at))
                || $input['level'] !== $expectedLevel) {
                throw ValidationException::withMessages([
                    'escalation' => 'Escalation is server-derived only after SLA expiry and must advance one level.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_workflow_escalations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'task_id' => $taskId,
                'escalation_key_hash' => $keyHash,
                'level' => $input['level'],
                'from_role_key' => $input['from_role_key'],
                'to_role_key' => $input['to_role_key'],
                'reason_code' => $input['reason_code'],
                'evidence_checksum' => $input['evidence_checksum'],
                'due_at' => $task->sla_due_at,
                'escalated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->update([
                    'priority' => 'critical',
                    'status' => 'escalated',
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, 'workflow.task.escalated', 'workflow_task', $taskId, $input['evidence_checksum']);

            return DB::table('tenant_workflow_escalations')->where('id', $id)->first();
        }, attempts: 3);
    }

    public function completeTask(User $actor, string $taskId, array $input): object
    {
        Gate::forUser($actor)->authorize('workflows.tasks.complete');

        return DB::transaction(function () use ($actor, $taskId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $this->advisoryLock("workflow-task-completion:{$tenantId}:{$taskId}");
            $task = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->lockForUpdate()
                ->firstOrFail();
            $decision = DB::table('tenant_workflow_decisions')
                ->where('tenant_id', $tenantId)
                ->where('task_id', $taskId)
                ->where('outcome', 'approve')
                ->latest('decided_at')
                ->first();

            if ($task->status === 'completed') {
                if ($decision
                    && hash_equals($decision->evidence_checksum, $input['decision_evidence_checksum'])
                    && $this->sameInstant($task->resolved_at, $input['completed_at'])
                    && $this->receiptEvidenceMatches(
                        'workflow.task.completed',
                        'workflow_task',
                        $taskId,
                        $actorHash,
                        $input['source_outcome_checksum'],
                    )) {
                    return $task;
                }

                throw ValidationException::withMessages([
                    'task' => 'Completion replay has conflicting decision, actor or source outcome evidence.',
                ]);
            }

            if ($task->status !== 'approved'
                || ! $decision
                || ! hash_equals($decision->evidence_checksum, $input['decision_evidence_checksum'])
                || hash_equals($decision->decided_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'task' => 'Completion requires the exact approved decision and a separate execution actor.',
                ]);
            }

            DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('id', $taskId)
                ->update([
                    'status' => 'completed',
                    'expected_version' => ((int) $task->expected_version) + 1,
                    'resolved_at' => $input['completed_at'],
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, 'workflow.task.completed', 'workflow_task', $taskId, $input['source_outcome_checksum']);

            return DB::table('tenant_workflow_tasks')->where('id', $taskId)->first();
        }, attempts: 3);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('workflows.reconcile');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['run_key']);
            $actorHash = $this->actorHash($actor);
            $this->advisoryLock("workflow-reconciliation-key:{$tenantId}:{$keyHash}");
            $existing = DB::table('tenant_workflow_reconciliations')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (int) $existing->source_task_count === (int) $input['source_task_count']
                    && (int) $existing->inbox_task_count === (int) $input['inbox_task_count']
                    && (int) $existing->assigned_task_count === (int) $input['assigned_task_count']
                    && (int) $existing->decision_count === (int) $input['decision_count']
                    && (int) $existing->terminal_task_count === (int) $input['terminal_task_count']
                    && (int) $existing->overdue_task_count === (int) $input['overdue_task_count']
                    && (int) $existing->control_count === (int) $input['control_count']
                    && (int) $existing->passed_control_count === (int) $input['passed_control_count']
                    && (int) $existing->blocking_item_count === (int) $input['blocking_item_count']
                    && hash_equals($existing->task_control_checksum, $input['task_control_checksum'])
                    && hash_equals($existing->decision_control_checksum, $input['decision_control_checksum'])
                    && hash_equals($existing->sla_control_checksum, $input['sla_control_checksum'])
                    && hash_equals($existing->report_checksum, $input['report_checksum'])
                    && hash_equals($existing->reconciled_by_hash, $actorHash)
                    && $this->sameInstant($existing->reconciled_at, $input['reconciled_at'])
                    && $this->receiptEvidenceMatches(
                        'workflow.reconciliation.recorded',
                        'workflow_reconciliation',
                        (string) $existing->id,
                        $actorHash,
                        $input['report_checksum'],
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages(['run_key' => 'Workflow reconciliation replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $taskCount = DB::table('tenant_workflow_tasks')->where('tenant_id', $tenantId)->count();
            $assignedCount = DB::table('tenant_workflow_assignments')
                ->where('tenant_id', $tenantId)
                ->distinct('task_id')
                ->count('task_id');
            $decisionCount = DB::table('tenant_workflow_decisions')->where('tenant_id', $tenantId)->count();
            $terminalCount = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['completed', 'rejected'])
                ->count();
            $overdueCount = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->whereNotIn('status', ['completed', 'rejected'])
                ->where('sla_due_at', '<', now())
                ->count();
            $passed = $taskCount === $input['source_task_count']
                && $taskCount === $input['inbox_task_count']
                && $assignedCount === $input['assigned_task_count']
                && $decisionCount === $input['decision_count']
                && $terminalCount === $input['terminal_task_count']
                && $overdueCount === $input['overdue_task_count']
                && $input['control_count'] === $input['passed_control_count']
                && $input['blocking_item_count'] === 0;

            $id = (string) Str::uuid7();
            DB::table('tenant_workflow_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key_hash' => $keyHash,
                'source_task_count' => $input['source_task_count'],
                'inbox_task_count' => $input['inbox_task_count'],
                'assigned_task_count' => $input['assigned_task_count'],
                'decision_count' => $input['decision_count'],
                'terminal_task_count' => $input['terminal_task_count'],
                'overdue_task_count' => $input['overdue_task_count'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'task_control_checksum' => $input['task_control_checksum'],
                'decision_control_checksum' => $input['decision_control_checksum'],
                'sla_control_checksum' => $input['sla_control_checksum'],
                'report_checksum' => $input['report_checksum'],
                'status' => $passed ? 'passed' : 'blocked',
                'reconciled_by_hash' => $actorHash,
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'workflow.reconciliation.recorded', 'workflow_reconciliation', $id, $input['report_checksum']);

            return [
                'data' => DB::table('tenant_workflow_reconciliations')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function advisoryLock(string $key): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }
    }

    /** @param array<string, mixed> $input */
    private function delegationEvidenceChecksum(string $taskId, array $input): string
    {
        return hash('sha256', json_encode([
            'task_id' => $taskId,
            'expected_version' => (int) $input['expected_version'],
            'requested_by_hash' => (string) $input['requested_by_hash'],
            'delegate_reference_hash' => (string) $input['delegate_reference_hash'],
            'scope_code' => (string) $input['scope_code'],
            'evidence_checksum' => (string) $input['evidence_checksum'],
            'starts_at' => Carbon::parse((string) $input['starts_at'])->utc()->toISOString(),
            'expires_at' => Carbon::parse((string) $input['expires_at'])->utc()->toISOString(),
        ], JSON_THROW_ON_ERROR));
    }

    private function sameInstant(mixed $stored, mixed $requested): bool
    {
        if ($stored === null || $requested === null) {
            return $stored === null && $requested === null;
        }

        return Carbon::parse((string) $stored)->equalTo(Carbon::parse((string) $requested));
    }

    private function nullableStringMatches(mixed $stored, mixed $requested): bool
    {
        if ($stored === null || $requested === null) {
            return $stored === null && $requested === null;
        }

        return hash_equals((string) $stored, (string) $requested);
    }

    private function receiptEvidenceMatches(
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        ?string $actorHash,
        string $checksum,
    ): bool {
        $query = DB::table('tenant_workflow_audit_receipts')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('event_type', $eventType)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('evidence_checksum', $checksum);

        if ($actorHash !== null) {
            $query->where('actor_hash', $actorHash);
        }

        return $query->exists();
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', implode('|', [
            $this->tenantContext->tenantId(),
            (string) $actor->getKey(),
            (string) $actor->email_verified_at?->getTimestamp(),
        ]));
    }

    private function hash(string $value): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$value);
    }

    private function receipt(User $actor, string $eventType, string $aggregateType, string $aggregateId, string $evidenceChecksum): void
    {
        DB::table('tenant_workflow_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $evidenceChecksum,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
