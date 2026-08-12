<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_data_quality_contracts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('contract_key_hash', 64);
            $table->string('domain_code', 64);
            $table->string('dataset_code', 80);
            $table->unsignedInteger('version');
            $table->char('schema_checksum', 64);
            $table->char('mapping_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->index();
            $table->timestampTz('effective_from')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'contract_key_hash']);
            $table->unique(['tenant_id', 'domain_code', 'dataset_code', 'version']);
        });

        Schema::create('tenant_data_quality_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('contract_id')->constrained('tenant_data_quality_contracts')->restrictOnDelete();
            $table->string('rule_code', 80);
            $table->string('rule_type', 32);
            $table->string('severity', 16);
            $table->jsonb('rule_definition');
            $table->char('rule_checksum', 64);
            $table->boolean('blocking')->default(false);
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'contract_id', 'rule_code']);
            $table->unique(['tenant_id', 'rule_checksum']);
        });

        Schema::create('tenant_data_quality_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('contract_id')->constrained('tenant_data_quality_contracts')->restrictOnDelete();
            $table->char('run_key_hash', 64);
            $table->string('source_system', 80);
            $table->char('source_snapshot_checksum', 64);
            $table->unsignedBigInteger('profiled_row_count');
            $table->unsignedInteger('expected_rule_count');
            $table->unsignedInteger('completed_rule_count')->default(0);
            $table->unsignedInteger('failed_rule_count')->default(0);
            $table->string('status', 28)->index();
            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
        });

        Schema::create('tenant_data_quality_rule_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('run_id')->constrained('tenant_data_quality_runs')->restrictOnDelete();
            $table->foreignUuid('rule_id')->constrained('tenant_data_quality_rules')->restrictOnDelete();
            $table->unsignedBigInteger('evaluated_row_count');
            $table->unsignedBigInteger('passed_row_count');
            $table->unsignedBigInteger('failed_row_count');
            $table->char('failure_sample_checksum', 64)->nullable();
            $table->char('result_checksum', 64);
            $table->timestampTz('observed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_id', 'rule_id']);
            $table->unique(['tenant_id', 'result_checksum']);
        });

        Schema::create('tenant_data_quality_exceptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('rule_result_id')->constrained('tenant_data_quality_rule_results')->restrictOnDelete();
            $table->char('exception_key_hash', 64);
            $table->char('record_reference_hash', 64);
            $table->string('severity', 16);
            $table->string('status', 28)->index();
            $table->char('assigned_steward_hash', 64)->nullable();
            $table->string('disposition_code', 48)->nullable();
            $table->char('evidence_checksum', 64);
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'exception_key_hash']);
        });

        Schema::create('tenant_duplicate_clusters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('cluster_key_hash', 64);
            $table->string('entity_type', 64);
            $table->unsignedInteger('member_count');
            $table->jsonb('member_reference_hashes');
            $table->char('survivor_reference_hash', 64)->nullable();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('evidence_checksum', 64);
            $table->string('status', 28)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'cluster_key_hash']);
        });

        Schema::create('tenant_data_remediation_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('plan_key_hash', 64);
            $table->string('domain_code', 64);
            $table->unsignedInteger('exception_count');
            $table->unsignedInteger('expected_action_count');
            $table->char('preview_checksum', 64);
            $table->char('rollback_checkpoint_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->string('status', 28)->index();
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_key_hash']);
        });

        Schema::create('tenant_data_remediation_actions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('tenant_data_remediation_plans')->restrictOnDelete();
            $table->unsignedInteger('sequence');
            $table->unsignedBigInteger('affected_row_count');
            $table->char('before_checksum', 64);
            $table->char('after_checksum', 64);
            $table->char('execution_receipt_checksum', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('executed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_id', 'sequence']);
            $table->unique(['tenant_id', 'execution_receipt_checksum']);
        });

        Schema::create('tenant_data_quality_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('reconciliation_key_hash', 64);
            $table->unsignedInteger('contract_count');
            $table->unsignedInteger('rule_count');
            $table->unsignedInteger('run_count');
            $table->unsignedInteger('exception_count');
            $table->unsignedInteger('duplicate_cluster_count');
            $table->unsignedInteger('remediation_action_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->char('identity_control_checksum', 64);
            $table->char('relationship_control_checksum', 64);
            $table->char('money_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('tenant_data_quality_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_code', 100);
            $table->string('aggregate_type', 48);
            $table->uuid('aggregate_id');
            $table->char('actor_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        $tables = [
            'tenant_data_quality_contracts',
            'tenant_data_quality_rules',
            'tenant_data_quality_runs',
            'tenant_data_quality_rule_results',
            'tenant_data_quality_exceptions',
            'tenant_duplicate_clusters',
            'tenant_data_remediation_plans',
            'tenant_data_remediation_actions',
            'tenant_data_quality_reconciliations',
            'tenant_data_quality_audit_receipts',
        ];

        foreach ($tables as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY {$table}_tenant_isolation ON {$table}
                 USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)
                 WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)",
            );
        }
    }

    public function down(): void
    {
        foreach ([
            'tenant_data_quality_audit_receipts',
            'tenant_data_quality_reconciliations',
            'tenant_data_remediation_actions',
            'tenant_data_remediation_plans',
            'tenant_duplicate_clusters',
            'tenant_data_quality_exceptions',
            'tenant_data_quality_rule_results',
            'tenant_data_quality_runs',
            'tenant_data_quality_rules',
            'tenant_data_quality_contracts',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
