<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_document_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('template_key_hash', 64);
            $table->unsignedInteger('version');
            $table->string('document_type', 64);
            $table->string('locale', 12);
            $table->string('page_profile', 32);
            $table->jsonb('allowed_formats');
            $table->jsonb('required_fields');
            $table->char('layout_checksum', 64);
            $table->char('policy_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->string('status', 24)->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'template_key_hash', 'version']);
            $table->index(['tenant_id', 'document_type', 'status']);
        });

        Schema::create('tenant_document_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('snapshot_key_hash', 64);
            $table->string('domain', 64);
            $table->string('purpose', 80);
            $table->string('data_classification', 24);
            $table->char('subject_scope_hash', 64);
            $table->char('query_signature', 64);
            $table->char('source_checksum', 64);
            $table->char('snapshot_checksum', 64);
            $table->unsignedBigInteger('source_record_count');
            $table->unsignedBigInteger('frozen_record_count');
            $table->char('captured_by_hash', 64);
            $table->timestampTz('captured_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'snapshot_key_hash']);
            $table->index(['tenant_id', 'domain', 'expires_at']);
        });

        Schema::create('tenant_document_render_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('template_id')->constrained('tenant_document_templates')->restrictOnDelete();
            $table->foreignUuid('snapshot_id')->constrained('tenant_document_snapshots')->restrictOnDelete();
            $table->char('render_key_hash', 64);
            $table->string('output_format', 24);
            $table->string('watermark_policy', 32);
            $table->string('redaction_policy', 32);
            $table->char('render_input_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('queued_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'render_key_hash']);
            $table->index(['tenant_id', 'status', 'queued_at']);
        });

        Schema::create('tenant_document_artifacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('render_job_id')->constrained('tenant_document_render_jobs')->restrictOnDelete();
            $table->char('artifact_key_hash', 64);
            $table->char('object_key_hash', 64);
            $table->char('content_checksum', 64);
            $table->char('verification_hash', 64);
            $table->string('media_type', 80);
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('page_count')->nullable();
            $table->unsignedBigInteger('row_count')->nullable();
            $table->string('status', 24)->index();
            $table->char('rendered_by_hash', 64);
            $table->timestampTz('rendered_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'artifact_key_hash']);
            $table->unique(['tenant_id', 'verification_hash']);
            $table->index(['tenant_id', 'status', 'expires_at']);
        });

        Schema::create('tenant_document_release_approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('artifact_id')->constrained('tenant_document_artifacts')->restrictOnDelete();
            $table->char('artifact_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->char('approval_evidence_checksum', 64);
            $table->timestampTz('approved_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'artifact_id']);
        });

        Schema::create('tenant_document_delivery_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('artifact_id')->constrained('tenant_document_artifacts')->restrictOnDelete();
            $table->char('delivery_key_hash', 64);
            $table->string('channel', 24);
            $table->char('destination_hash', 64);
            $table->char('provider_receipt_hash', 64);
            $table->unsignedInteger('copy_count')->default(1);
            $table->string('status', 24)->index();
            $table->char('delivered_by_hash', 64);
            $table->timestampTz('delivered_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'delivery_key_hash']);
            $table->index(['tenant_id', 'artifact_id', 'channel']);
        });

        Schema::create('tenant_document_revocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('artifact_id')->constrained('tenant_document_artifacts')->restrictOnDelete();
            $table->char('revocation_key_hash', 64);
            $table->char('reason_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('verified_by_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('revoked_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'artifact_id']);
            $table->unique(['tenant_id', 'revocation_key_hash']);
        });

        Schema::create('tenant_document_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->unsignedBigInteger('snapshot_record_count');
            $table->unsignedBigInteger('rendered_record_count');
            $table->unsignedInteger('artifact_count');
            $table->unsignedInteger('released_artifact_count');
            $table->unsignedInteger('delivery_receipt_count');
            $table->unsignedInteger('revoked_artifact_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedBigInteger('blocking_item_count');
            $table->char('snapshot_control_checksum', 64);
            $table->char('artifact_control_checksum', 64);
            $table->char('delivery_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
        });

        Schema::create('tenant_document_audit_receipts', function (Blueprint $table): void {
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
                'tenant_document_templates',
                'tenant_document_snapshots',
                'tenant_document_render_jobs',
                'tenant_document_artifacts',
                'tenant_document_release_approvals',
                'tenant_document_delivery_receipts',
                'tenant_document_revocations',
                'tenant_document_reconciliation_runs',
                'tenant_document_audit_receipts',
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
        Schema::dropIfExists('tenant_document_audit_receipts');
        Schema::dropIfExists('tenant_document_reconciliation_runs');
        Schema::dropIfExists('tenant_document_revocations');
        Schema::dropIfExists('tenant_document_delivery_receipts');
        Schema::dropIfExists('tenant_document_release_approvals');
        Schema::dropIfExists('tenant_document_artifacts');
        Schema::dropIfExists('tenant_document_render_jobs');
        Schema::dropIfExists('tenant_document_snapshots');
        Schema::dropIfExists('tenant_document_templates');
    }
};
