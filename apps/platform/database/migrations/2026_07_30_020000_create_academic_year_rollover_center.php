<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_academic_year_rollover_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_academic_session_id');
            $table->uuid('target_academic_session_id');
            $table->char('plan_key_hash', 64);
            $table->string('academic_year_code', 32);
            $table->string('timezone', 64);
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('expected_student_count');
            $table->unsignedInteger('expected_section_count');
            $table->char('source_scope_checksum', 64);
            $table->char('target_structure_checksum', 64);
            $table->char('rollback_checkpoint_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_key_hash']);
            $table->unique(['tenant_id', 'source_academic_session_id', 'target_academic_session_id', 'version']);
            $table->index(['tenant_id', 'status', 'academic_year_code']);
        });

        Schema::create('tenant_academic_year_rollover_readiness', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_academic_year_rollover_plans')->restrictOnDelete();
            $table->char('snapshot_key_hash', 64);
            $table->unsignedBigInteger('expected_result_lock_count');
            $table->unsignedBigInteger('observed_result_lock_count');
            $table->unsignedBigInteger('open_finance_item_count');
            $table->unsignedBigInteger('unresolved_attendance_item_count');
            $table->unsignedBigInteger('structure_mapping_blocker_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->char('result_control_checksum', 64);
            $table->char('finance_control_checksum', 64);
            $table->char('operations_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('assessed_by_hash', 64);
            $table->timestampTz('assessed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'snapshot_key_hash']);
            $table->index(['tenant_id', 'plan_id', 'status']);
        });

        Schema::create('tenant_academic_year_rollover_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_academic_year_rollover_plans')->restrictOnDelete();
            $table->char('decision_key_hash', 64);
            $table->char('student_reference_hash', 64);
            $table->char('source_section_reference_hash', 64);
            $table->char('target_section_reference_hash', 64)->nullable();
            $table->string('decision', 24);
            $table->unsignedBigInteger('fee_carry_forward_minor')->default(0);
            $table->unsignedInteger('sequence');
            $table->char('evidence_checksum', 64);
            $table->char('recorded_by_hash', 64);
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'decision_key_hash']);
            $table->unique(['tenant_id', 'plan_id', 'student_reference_hash']);
            $table->unique(['tenant_id', 'plan_id', 'sequence']);
            $table->index(['tenant_id', 'plan_id', 'decision']);
        });

        Schema::create('tenant_academic_year_rollover_approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_academic_year_rollover_plans')->restrictOnDelete();
            $table->char('decision_set_checksum', 64);
            $table->char('readiness_report_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->char('approval_evidence_checksum', 64);
            $table->timestampTz('approved_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'plan_id']);
        });

        Schema::create('tenant_academic_year_rollover_chunks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_academic_year_rollover_plans')->restrictOnDelete();
            $table->char('chunk_key_hash', 64);
            $table->unsignedInteger('sequence');
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedBigInteger('promoted_count');
            $table->unsignedBigInteger('retained_count');
            $table->unsignedBigInteger('graduated_count');
            $table->unsignedBigInteger('closed_count');
            $table->unsignedBigInteger('ledger_debit_minor');
            $table->unsignedBigInteger('ledger_credit_minor');
            $table->char('source_checksum', 64);
            $table->char('target_checksum', 64);
            $table->char('prior_checkpoint_checksum', 64);
            $table->char('chunk_receipt_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('executed_by_hash', 64);
            $table->timestampTz('executed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'chunk_key_hash']);
            $table->unique(['tenant_id', 'plan_id', 'sequence']);
            $table->index(['tenant_id', 'plan_id', 'status']);
        });

        Schema::create('tenant_academic_year_rollover_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_academic_year_rollover_plans')->restrictOnDelete();
            $table->char('run_key_hash', 64);
            $table->unsignedBigInteger('decision_count');
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedBigInteger('ledger_debit_minor');
            $table->unsignedBigInteger('ledger_credit_minor');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedBigInteger('blocking_item_count');
            $table->char('student_control_checksum', 64);
            $table->char('finance_control_checksum', 64);
            $table->char('operations_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('reconciled_by_hash', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
            $table->index(['tenant_id', 'plan_id', 'status']);
        });

        Schema::create('tenant_academic_year_rollover_rollbacks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_academic_year_rollover_plans')->restrictOnDelete();
            $table->char('rollback_key_hash', 64);
            $table->char('checkpoint_checksum', 64);
            $table->unsignedBigInteger('expected_restore_count');
            $table->unsignedBigInteger('observed_restore_count');
            $table->char('restore_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('verified_by_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('rolled_back_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'rollback_key_hash']);
            $table->index(['tenant_id', 'plan_id', 'status']);
        });

        Schema::create('tenant_academic_year_rollover_audit_receipts', function (Blueprint $table): void {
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
                'tenant_academic_year_rollover_plans',
                'tenant_academic_year_rollover_readiness',
                'tenant_academic_year_rollover_decisions',
                'tenant_academic_year_rollover_approvals',
                'tenant_academic_year_rollover_chunks',
                'tenant_academic_year_rollover_reconciliations',
                'tenant_academic_year_rollover_rollbacks',
                'tenant_academic_year_rollover_audit_receipts',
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
        Schema::dropIfExists('tenant_academic_year_rollover_audit_receipts');
        Schema::dropIfExists('tenant_academic_year_rollover_rollbacks');
        Schema::dropIfExists('tenant_academic_year_rollover_reconciliations');
        Schema::dropIfExists('tenant_academic_year_rollover_chunks');
        Schema::dropIfExists('tenant_academic_year_rollover_approvals');
        Schema::dropIfExists('tenant_academic_year_rollover_decisions');
        Schema::dropIfExists('tenant_academic_year_rollover_readiness');
        Schema::dropIfExists('tenant_academic_year_rollover_plans');
    }
};
