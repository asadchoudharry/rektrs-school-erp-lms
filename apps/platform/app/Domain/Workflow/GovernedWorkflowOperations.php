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
            $existing = DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $tenantId)
                ->where('definition_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->definition_checksum, $input['definition_checksum'])) {
                    throw ValidationException::withMessages([
                        'definition_key' => 'Workflow definition replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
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
                'requested_by_hash' => $this->actorHash($actor),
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
            $definition = DB::table('tenant_workflow_definitions')
                ->where('id', $definitionId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = $this->actorHash($actor);

            if ($definition->status !== 'pending_approval'
                || hash_equals($definition->requested_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'definition' => 'Definition activation requires pending evidence and a different authorized approver.',
                ]);
            }

            DB::table('tenant_workflow_definitions')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('workflow_code', $definition->workflow_code)
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            DB::table('tenant_workflow_definitions')->where('id', $definitionId)->update([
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
            $definition = DB::table('tenant_workflow_definitions')
                ->where('id', $input['definition_id'])
                ->lockForUpdate()
                ->firstOrFail();
            if ($definition->status !== 'active' || $definition->source_domain !== $input['source_domain']) {
                throw ValidationException::withMessages([
                    'definition_id' => 'A task requires an active definition from the same source domain.',
                ]);
            }
            if (Carbon::parse($input['sla_due_at'])->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages(['sla_due_at' => 'Task SLA must expire in the future.']);
            }

            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['task_key']);
            $existing = DB::table('tenant_workflow_tasks')
                ->where('tenant_id', $tenantId)
                ->where('task_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals($existing->payload_checksum, $input['payload_checksum'])) {
                    throw ValidationException::withMessages(['task_key' => 'Task replay has conflicting source evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            $actorHash = $this->actorHash($actor);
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
                'assignment_key_hash' => $this->hash($input['assignment_key']),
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
            $task = DB::table('tenant_workflow_tasks')->where('id', $taskId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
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
                'tenant_id' => $this->tenantContext->tenantId(),
                'task_id' => $taskId,
                'delegation_key_hash' => $this->hash($input['delegation_key']),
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
            DB::table('tenant_workflow_tasks')->where('id', $taskId)->update([
                'expected_version' => ((int) $task->expected_version) + 1,
                'status' => 'delegated',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'workflow.task.delegated', 'workflow_task', $taskId, $input['evidence_checksum']);

            return DB::table('tenant_workflow_tasks')->where('id', $taskId)->first();
        }, attempts: 3);
    }

    public function decideTask(User $actor, string $taskId, array $input): array
    {
        Gate::forUser($actor)->authorize('workflows.tasks.decide');

        return DB::transaction(function () use ($actor, $taskId, $input): array {
            $task = DB::table('tenant_workflow_tasks')->where('id', $taskId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['decision_key']);
            $existing = DB::table('tenant_workflow_decisions')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('decision_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->evidence_checksum, $input['evidence_checksum'])) {
                    throw ValidationException::withMessages(['decision_key' => 'Decision replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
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
                'tenant_id' => $this->tenantContext->tenantId(),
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

            $status = match ($input['outcome']) {
                'approve' => 'approved',
                'reject' => 'rejected',
                default => 'returned',
            };
            DB::table('tenant_workflow_tasks')->where('id', $taskId)->update([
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
            $task = DB::table('tenant_workflow_tasks')->where('id', $taskId)->lockForUpdate()->firstOrFail();
            $expectedLevel = ((int) DB::table('tenant_workflow_escalations')->where('task_id', $taskId)->max('level')) + 1;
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
                'tenant_id' => $this->tenantContext->tenantId(),
                'task_id' => $taskId,
                'escalation_key_hash' => $this->hash($input['escalation_key']),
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
            DB::table('tenant_workflow_tasks')->where('id', $taskId)->update([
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
            $task = DB::table('tenant_workflow_tasks')->where('id', $taskId)->lockForUpdate()->firstOrFail();
            $decision = DB::table('tenant_workflow_decisions')
                ->where('task_id', $taskId)
                ->where('outcome', 'approve')
                ->latest('decided_at')
                ->first();
            $actorHash = $this->actorHash($actor);

            if ($task->status !== 'approved'
                || ! $decision
                || ! hash_equals($decision->evidence_checksum, $input['decision_evidence_checksum'])
                || hash_equals($decision->decided_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'task' => 'Completion requires the exact approved decision and a separate execution actor.',
                ]);
            }

            DB::table('tenant_workflow_tasks')->where('id', $taskId)->update([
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
            $existing = DB::table('tenant_workflow_reconciliations')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals($existing->report_checksum, $input['report_checksum'])) {
                    throw ValidationException::withMessages(['run_key' => 'Workflow reconciliation replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $taskCount = DB::table('tenant_workflow_tasks')->count();
            $assignedCount = DB::table('tenant_workflow_assignments')->distinct('task_id')->count('task_id');
            $decisionCount = DB::table('tenant_workflow_decisions')->count();
            $terminalCount = DB::table('tenant_workflow_tasks')->whereIn('status', ['completed', 'rejected'])->count();
            $overdueCount = DB::table('tenant_workflow_tasks')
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
                'reconciled_by_hash' => $this->actorHash($actor),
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
