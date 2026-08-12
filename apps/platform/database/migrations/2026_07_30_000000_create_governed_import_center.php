<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_import_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('template_key_hash', 64);
            $table->unsignedInteger('version');
            $table->string('domain', 64);
            $table->jsonb('required_columns');
            $table->jsonb('foreign_key_rules');
            $table->char('schema_signature', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->string('status', 24)->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'template_key_hash', 'version']);
            $table->index(['tenant_id', 'domain', 'status']);
        });

        Schema::create('tenant_import_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('template_id')->constrained('tenant_import_templates')->restrictOnDelete();
            $table->char('batch_key_hash', 64);
            $table->string('source_system', 80);
            $table->char('source_fingerprint', 64);
            $table->char('source_checksum', 64);
            $table->char('mapping_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedInteger('chunk_size')->default(500);
            $table->string('status', 32)->index();
            $table->char('requested_by_hash', 64);
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'batch_key_hash']);
            $table->unique(['tenant_id', 'source_fingerprint']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });

        Schema::create('tenant_import_validation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('tenant_import_batches')->cascadeOnDelete();
            $table->char('validation_key_hash', 64);
            $table->unsignedBigInteger('valid_row_count');
            $table->unsignedBigInteger('invalid_row_count');
            $table->unsignedBigInteger('duplicate_row_count');
            $table->unsignedBigInteger('orphan_row_count');
            $table->unsignedBigInteger('blocking_item_count');
            $table->char('schema_signature', 64);
            $table->char('report_checksum', 64);
            $table->char('error_artifact_checksum', 64)->nullable();
            $table->string('status', 24)->index();
            $table->char('recorded_by_hash', 64);
            $table->timestampTz('validated_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'validation_key_hash']);
            $table->index(['tenant_id', 'batch_id', 'status']);
        });

        Schema::create('tenant_import_batch_approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('tenant_import_batches')->cascadeOnDelete();
            $table->char('validation_report_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->char('approval_evidence_checksum', 64);
            $table->timestampTz('approved_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'batch_id']);
        });

        Schema::create('tenant_import_chunks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('tenant_import_batches')->cascadeOnDelete();
            $table->char('chunk_key_hash', 64);
            $table->unsignedInteger('ordinal');
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedBigInteger('rejected_row_count');
            $table->char('source_checksum', 64);
            $table->char('target_checksum', 64);
            $table->char('checkpoint_checksum', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('executed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'chunk_key_hash']);
            $table->unique(['tenant_id', 'batch_id', 'ordinal']);
        });

        Schema::create('tenant_import_rollback_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('tenant_import_batches')->cascadeOnDelete();
            $table->char('rollback_key_hash', 64);
            $table->unsignedBigInteger('expected_record_count');
            $table->unsignedBigInteger('reverted_record_count');
            $table->char('pre_rollback_checksum', 64);
            $table->char('post_rollback_checksum', 64);
            $table->char('executed_by_hash', 64);
            $table->char('verified_by_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('rolled_back_at');
            $table->timestampTz('verified_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'rollback_key_hash']);
        });

        Schema::create('tenant_import_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('tenant_import_batches')->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedBigInteger('rejected_row_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedBigInteger('blocking_item_count');
            $table->char('relationship_checksum', 64);
            $table->char('money_control_checksum', 64)->nullable();
            $table->char('report_checksum', 64);
            $table->char('rollback_checkpoint_checksum', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
            $table->index(['tenant_id', 'batch_id', 'status']);
        });

        Schema::create('tenant_import_audit_receipts', function (Blueprint $table): void {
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
                'tenant_import_templates',
                'tenant_import_batches',
                'tenant_import_validation_runs',
                'tenant_import_batch_approvals',
                'tenant_import_chunks',
                'tenant_import_rollback_receipts',
                'tenant_import_reconciliation_runs',
                'tenant_import_audit_receipts',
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
        Schema::dropIfExists('tenant_import_audit_receipts');
        Schema::dropIfExists('tenant_import_reconciliation_runs');
        Schema::dropIfExists('tenant_import_rollback_receipts');
        Schema::dropIfExists('tenant_import_chunks');
        Schema::dropIfExists('tenant_import_batch_approvals');
        Schema::dropIfExists('tenant_import_validation_runs');
        Schema::dropIfExists('tenant_import_batches');
        Schema::dropIfExists('tenant_import_templates');
    }
};
