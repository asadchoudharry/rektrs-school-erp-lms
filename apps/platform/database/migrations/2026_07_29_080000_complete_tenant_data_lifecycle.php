<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_data_retention_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('data_region', 40);
            $table->jsonb('retention_rules');
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('policy_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'version']);
            $table->index(['tenant_id', 'status', 'effective_at']);
        });

        Schema::create('tenant_legal_holds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('hold_key_hash', 64);
            $table->string('scope_type', 40);
            $table->char('record_reference_hash', 64);
            $table->string('reason_code', 64);
            $table->string('status', 24)->index();
            $table->char('placed_by_hash', 64);
            $table->char('released_by_hash', 64)->nullable();
            $table->char('evidence_checksum', 64);
            $table->char('release_evidence_checksum', 64)->nullable();
            $table->timestampTz('placed_at');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'hold_key_hash']);
            $table->index(['tenant_id', 'scope_type', 'status']);
        });

        Schema::create('tenant_data_subject_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('request_key_hash', 64);
            $table->string('request_type', 32);
            $table->string('jurisdiction', 24);
            $table->char('subject_reference_hash', 64);
            $table->char('verification_evidence_checksum', 64);
            $table->string('status', 24)->index();
            $table->string('disposition_code', 64)->nullable();
            $table->char('disposition_checksum', 64)->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('due_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->index(['tenant_id', 'request_type', 'status', 'due_at']);
        });

        Schema::create('tenant_data_export_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('data_subject_request_id')
                ->nullable()
                ->constrained('tenant_data_subject_requests')
                ->nullOnDelete();
            $table->char('export_key_hash', 64);
            $table->string('purpose_code', 64);
            $table->string('legal_basis_code', 64);
            $table->jsonb('dataset_scopes');
            $table->string('format', 16);
            $table->string('status', 32)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('request_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->char('object_reference_hash', 64)->nullable();
            $table->char('artifact_checksum', 64)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'export_key_hash']);
            $table->index(['tenant_id', 'purpose_code', 'status', 'expires_at']);
        });

        Schema::create('tenant_offboarding_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('final_export_id')
                ->nullable()
                ->constrained('tenant_data_export_jobs')
                ->nullOnDelete();
            $table->char('request_key_hash', 64);
            $table->string('reason_code', 64);
            $table->string('status', 32)->index();
            $table->unsignedInteger('expected_tenant_version');
            $table->unsignedInteger('retention_policy_version');
            $table->unsignedInteger('active_legal_hold_count');
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('inventory_checksum', 64);
            $table->char('rollback_plan_checksum', 64);
            $table->char('key_destruction_plan_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('requested_for');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->index(['tenant_id', 'status', 'requested_for']);
        });

        Schema::create('tenant_destruction_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('offboarding_request_id')
                ->constrained('tenant_offboarding_requests')
                ->cascadeOnDelete();
            $table->char('receipt_key_hash', 64);
            $table->char('provider_reference_hash', 64);
            $table->unsignedInteger('expected_key_count');
            $table->unsignedInteger('destroyed_key_count');
            $table->unsignedBigInteger('expected_object_count');
            $table->unsignedBigInteger('destroyed_object_count');
            $table->unsignedBigInteger('expected_record_count');
            $table->unsignedBigInteger('destroyed_record_count');
            $table->string('status', 24)->index();
            $table->char('executed_by_hash', 64);
            $table->char('verified_by_hash', 64);
            $table->char('provider_attestation_checksum', 64);
            $table->char('control_totals_checksum', 64);
            $table->timestampTz('destroyed_at');
            $table->timestampTz('verified_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'receipt_key_hash']);
            $table->index(['tenant_id', 'status', 'verified_at']);
        });

        Schema::create('tenant_data_lifecycle_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->string('aggregate_type', 80);
            $table->uuid('aggregate_id');
            $table->char('actor_hash', 64);
            $table->char('before_checksum', 64)->nullable();
            $table->char('after_checksum', 64);
            $table->char('receipt_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id', 'occurred_at']);
            $table->index(['tenant_id', 'event_type', 'occurred_at']);
        });

        Schema::create('tenant_data_lifecycle_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->string('source_system', 80);
            $table->char('source_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedInteger('retention_policy_count');
            $table->unsignedInteger('legal_hold_count');
            $table->unsignedInteger('subject_request_count');
            $table->unsignedInteger('export_job_count');
            $table->unsignedInteger('offboarding_request_count');
            $table->unsignedInteger('destruction_receipt_count');
            $table->unsignedInteger('audit_receipt_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('status', 24)->index();
            $table->char('report_checksum', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
            $table->index(['tenant_id', 'status', 'reconciled_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'tenant_data_retention_policies',
                'tenant_legal_holds',
                'tenant_data_subject_requests',
                'tenant_data_export_jobs',
                'tenant_offboarding_requests',
                'tenant_destruction_receipts',
                'tenant_data_lifecycle_audit_receipts',
                'tenant_data_lifecycle_reconciliation_runs',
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
        Schema::dropIfExists('tenant_data_lifecycle_reconciliation_runs');
        Schema::dropIfExists('tenant_data_lifecycle_audit_receipts');
        Schema::dropIfExists('tenant_destruction_receipts');
        Schema::dropIfExists('tenant_offboarding_requests');
        Schema::dropIfExists('tenant_data_export_jobs');
        Schema::dropIfExists('tenant_data_subject_requests');
        Schema::dropIfExists('tenant_legal_holds');
        Schema::dropIfExists('tenant_data_retention_policies');
    }
};
