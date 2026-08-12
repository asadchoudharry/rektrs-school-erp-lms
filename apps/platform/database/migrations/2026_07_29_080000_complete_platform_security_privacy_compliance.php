<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('policy_key_hash', 64);
            $table->unsignedInteger('version');
            $table->string('status', 32)->index();
            $table->char('classification_catalog_checksum', 64);
            $table->char('retention_schedule_checksum', 64);
            $table->char('transfer_rules_checksum', 64);
            $table->char('minor_safety_checksum', 64);
            $table->char('request_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'policy_key_hash', 'version']);
            $table->index(['tenant_id', 'status', 'effective_at']);
        });

        Schema::create('privacy_rights_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('request_key_hash', 64);
            $table->char('subject_reference_hash', 64);
            $table->string('request_type', 32);
            $table->string('jurisdiction', 16);
            $table->string('lawful_basis_code', 64);
            $table->string('status', 32)->index();
            $table->char('identity_evidence_checksum', 64);
            $table->char('scope_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('decided_by_hash', 64)->nullable();
            $table->char('decision_evidence_checksum', 64)->nullable();
            $table->timestampTz('due_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('fulfilled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->index(['tenant_id', 'status', 'due_at']);
        });

        Schema::create('security_key_rotation_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('request_key_hash', 64);
            $table->char('key_reference_hash', 64);
            $table->string('scope_code', 40);
            $table->char('current_version_checksum', 64);
            $table->char('target_version_checksum', 64);
            $table->string('status', 32)->index();
            $table->char('dry_run_checksum', 64);
            $table->char('rollback_plan_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->index(['tenant_id', 'scope_code', 'status', 'expires_at']);
        });

        Schema::create('vendor_security_assessments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('assessment_key_hash', 64);
            $table->char('vendor_reference_hash', 64);
            $table->string('service_category', 64);
            $table->string('data_access_level', 32);
            $table->string('processing_region', 32);
            $table->jsonb('assurance_frameworks');
            $table->unsignedInteger('critical_finding_count');
            $table->unsignedInteger('high_finding_count');
            $table->unsignedInteger('medium_finding_count');
            $table->string('residual_risk', 24);
            $table->string('status', 32)->index();
            $table->char('subprocessor_checksum', 64);
            $table->char('dpa_checksum', 64);
            $table->char('evidence_checksum', 64);
            $table->char('assessed_by_hash', 64);
            $table->timestampTz('assessed_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'assessment_key_hash']);
            $table->index(['tenant_id', 'status', 'expires_at']);
        });

        Schema::create('security_findings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('finding_key_hash', 64);
            $table->string('control_key', 100);
            $table->string('severity', 24);
            $table->string('status', 24)->index();
            $table->char('asset_reference_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->char('owner_hash', 64);
            $table->timestampTz('due_at');
            $table->char('resolution_checksum', 64)->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'finding_key_hash']);
            $table->index(['tenant_id', 'severity', 'status', 'due_at']);
        });

        Schema::create('security_finding_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finding_id')->constrained('security_findings')->cascadeOnDelete();
            $table->char('event_key_hash', 64);
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->char('actor_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'event_key_hash']);
            $table->index(['tenant_id', 'finding_id', 'occurred_at']);
        });

        Schema::create('compliance_attestations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('attestation_key_hash', 64);
            $table->string('framework_key', 64);
            $table->char('scope_checksum', 64);
            $table->char('evidence_bundle_checksum', 64);
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('exception_count');
            $table->string('status', 24)->index();
            $table->char('attested_by_hash', 64);
            $table->timestampTz('attested_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'attestation_key_hash']);
            $table->index(['tenant_id', 'framework_key', 'status', 'expires_at']);
        });

        Schema::create('security_audit_receipts', function (Blueprint $table): void {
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
        });

        Schema::create('security_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->string('source_system', 80);
            $table->char('source_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedInteger('policy_count');
            $table->unsignedInteger('rights_request_count');
            $table->unsignedInteger('key_rotation_count');
            $table->unsignedInteger('vendor_assessment_count');
            $table->unsignedInteger('finding_count');
            $table->unsignedInteger('attestation_count');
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
                'security_policy_versions',
                'privacy_rights_requests',
                'security_key_rotation_requests',
                'vendor_security_assessments',
                'security_findings',
                'security_finding_events',
                'compliance_attestations',
                'security_audit_receipts',
                'security_reconciliation_runs',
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
        Schema::dropIfExists('security_reconciliation_runs');
        Schema::dropIfExists('security_audit_receipts');
        Schema::dropIfExists('compliance_attestations');
        Schema::dropIfExists('security_finding_events');
        Schema::dropIfExists('security_findings');
        Schema::dropIfExists('vendor_security_assessments');
        Schema::dropIfExists('security_key_rotation_requests');
        Schema::dropIfExists('privacy_rights_requests');
        Schema::dropIfExists('security_policy_versions');
    }
};
