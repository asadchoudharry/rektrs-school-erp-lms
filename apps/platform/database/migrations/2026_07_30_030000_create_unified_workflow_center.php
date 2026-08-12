<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_workflow_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('definition_key_hash', 64);
            $table->string('workflow_code', 80);
            $table->string('source_domain', 48);
            $table->unsignedInteger('version');
            $table->unsignedInteger('step_count');
            $table->unsignedInteger('approval_quorum')->default(1);
            $table->unsignedInteger('sla_minutes');
            $table->char('definition_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->index();
            $table->timestampTz('active_from')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'definition_key_hash']);
            $table->unique(['tenant_id', 'workflow_code', 'version']);
            $table->index(['tenant_id', 'source_domain', 'status']);
        });

        Schema::create('tenant_workflow_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('definition_id')->constrained('tenant_workflow_definitions')->restrictOnDelete();
            $table->char('task_key_hash', 64);
            $table->string('source_domain', 48);
            $table->string('source_type', 80);
            $table->char('source_reference_hash', 64);
            $table->char('subject_reference_hash', 64);
            $table->string('title_code', 100);
            $table->string('priority', 16)->index();
            $table->unsignedInteger('current_step')->default(1);
            $table->unsignedInteger('expected_version')->default(1);
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('payload_checksum', 64);
            $table->timestampTz('sla_due_at')->index();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'task_key_hash']);
            $table->unique(['tenant_id', 'source_domain', 'source_type', 'source_reference_hash']);
            $table->index(['tenant_id', 'status', 'priority', 'sla_due_at']);
        });

        Schema::create('tenant_workflow_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained('tenant_workflow_tasks')->restrictOnDelete();
            $table->char('assignment_key_hash', 64);
            $table->string('role_key', 80);
            $table->char('assignee_reference_hash', 64)->nullable();
            $table->unsignedInteger('sequence');
            $table->string('status', 24)->index();
            $table->char('assigned_by_hash', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'assignment_key_hash']);
            $table->unique(['tenant_id', 'task_id', 'sequence']);
            $table->index(['tenant_id', 'role_key', 'status', 'expires_at']);
        });

        Schema::create('tenant_workflow_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained('tenant_workflow_tasks')->restrictOnDelete();
            $table->char('decision_key_hash', 64);
            $table->unsignedInteger('expected_version');
            $table->string('outcome', 16);
            $table->string('reason_code', 64);
            $table->char('evidence_checksum', 64);
            $table->char('decided_by_hash', 64);
            $table->timestampTz('decided_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'decision_key_hash']);
            $table->unique(['tenant_id', 'task_id', 'expected_version']);
            $table->index(['tenant_id', 'task_id', 'outcome']);
        });

        Schema::create('tenant_workflow_delegations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained('tenant_workflow_tasks')->restrictOnDelete();
            $table->char('delegation_key_hash', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->char('delegate_reference_hash', 64);
            $table->string('scope_code', 80);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'delegation_key_hash']);
            $table->index(['tenant_id', 'task_id', 'expires_at']);
        });

        Schema::create('tenant_workflow_escalations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained('tenant_workflow_tasks')->restrictOnDelete();
            $table->char('escalation_key_hash', 64);
            $table->unsignedInteger('level');
            $table->string('from_role_key', 80);
            $table->string('to_role_key', 80);
            $table->string('reason_code', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('due_at');
            $table->timestampTz('escalated_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'escalation_key_hash']);
            $table->unique(['tenant_id', 'task_id', 'level']);
            $table->index(['tenant_id', 'to_role_key', 'escalated_at']);
        });

        Schema::create('tenant_workflow_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->unsignedBigInteger('source_task_count');
            $table->unsignedBigInteger('inbox_task_count');
            $table->unsignedBigInteger('assigned_task_count');
            $table->unsignedBigInteger('decision_count');
            $table->unsignedBigInteger('terminal_task_count');
            $table->unsignedBigInteger('overdue_task_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedBigInteger('blocking_item_count');
            $table->char('task_control_checksum', 64);
            $table->char('decision_control_checksum', 64);
            $table->char('sla_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('reconciled_by_hash', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
            $table->index(['tenant_id', 'status', 'reconciled_at']);
        });

        Schema::create('tenant_workflow_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->string('aggregate_type', 64);
            $table->uuid('aggregate_id');
            $table->char('actor_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id', 'occurred_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'tenant_workflow_definitions',
                'tenant_workflow_tasks',
                'tenant_workflow_assignments',
                'tenant_workflow_decisions',
                'tenant_workflow_delegations',
                'tenant_workflow_escalations',
                'tenant_workflow_reconciliations',
                'tenant_workflow_audit_receipts',
            ] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement(
                    "CREATE POLICY tenant_isolation ON {$table} ".
                    "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
                    "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_workflow_audit_receipts');
        Schema::dropIfExists('tenant_workflow_reconciliations');
        Schema::dropIfExists('tenant_workflow_escalations');
        Schema::dropIfExists('tenant_workflow_delegations');
        Schema::dropIfExists('tenant_workflow_decisions');
        Schema::dropIfExists('tenant_workflow_assignments');
        Schema::dropIfExists('tenant_workflow_tasks');
        Schema::dropIfExists('tenant_workflow_definitions');
    }
};
