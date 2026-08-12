<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_service_health_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('observation_key_hash', 64);
            $table->string('service_key', 80);
            $table->string('region_key', 80);
            $table->unsignedBigInteger('request_count');
            $table->unsignedBigInteger('success_count');
            $table->unsignedSmallInteger('availability_basis_points');
            $table->unsignedSmallInteger('error_rate_basis_points');
            $table->unsignedInteger('p95_latency_ms');
            $table->unsignedInteger('target_latency_ms');
            $table->unsignedSmallInteger('target_availability_basis_points');
            $table->unsignedInteger('error_budget_burn_basis_points');
            $table->string('status', 24)->index();
            $table->char('source_checksum', 64);
            $table->timestampTz('window_starts_at');
            $table->timestampTz('window_ends_at');
            $table->timestampTz('observed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'observation_key_hash']);
            $table->index(['tenant_id', 'service_key', 'window_ends_at']);
        });

        Schema::create('operations_queue_health_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('observation_key_hash', 64);
            $table->string('queue_key', 80);
            $table->unsignedBigInteger('queue_depth');
            $table->unsignedInteger('oldest_age_seconds');
            $table->unsignedInteger('failed_count');
            $table->unsignedInteger('dead_letter_count');
            $table->unsignedInteger('depth_threshold');
            $table->unsignedInteger('age_threshold_seconds');
            $table->string('status', 24)->index();
            $table->char('worker_set_checksum', 64);
            $table->char('source_checksum', 64);
            $table->timestampTz('observed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'observation_key_hash']);
            $table->index(['tenant_id', 'queue_key', 'observed_at']);
        });

        Schema::create('operations_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('incident_key_hash', 64);
            $table->string('severity', 8)->index();
            $table->string('summary_code', 80);
            $table->jsonb('affected_capability_keys');
            $table->string('status', 24)->index();
            $table->char('opened_by_hash', 64);
            $table->char('incident_commander_hash', 64)->nullable();
            $table->char('symptom_checksum', 64);
            $table->char('resolution_checksum', 64)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('mitigated_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('postmortem_due_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'incident_key_hash']);
            $table->index(['tenant_id', 'severity', 'status', 'started_at']);
        });

        Schema::create('operations_incident_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('incident_id')->constrained('operations_incidents')->cascadeOnDelete();
            $table->char('event_key_hash', 64);
            $table->string('transition', 24);
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->char('actor_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'event_key_hash']);
            $table->index(['tenant_id', 'incident_id', 'occurred_at']);
        });

        Schema::create('operations_action_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('request_key_hash', 64);
            $table->string('action_type', 40);
            $table->char('resource_reference_hash', 64);
            $table->string('reason_code', 64);
            $table->string('status', 32)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('request_checksum', 64);
            $table->char('dry_run_checksum', 64);
            $table->char('rollback_plan_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->index(['tenant_id', 'action_type', 'status', 'expires_at']);
        });

        Schema::create('operations_restore_verifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('verification_key_hash', 64);
            $table->char('backup_reference_hash', 64);
            $table->char('restore_environment_hash', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('restored_row_count');
            $table->unsignedInteger('measured_rpo_seconds');
            $table->unsignedInteger('measured_rto_seconds');
            $table->boolean('control_totals_match');
            $table->string('status', 24)->index();
            $table->char('executed_by_hash', 64);
            $table->char('verified_by_hash', 64);
            $table->char('control_totals_checksum', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('restored_at');
            $table->timestampTz('verified_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'verification_key_hash']);
            $table->index(['tenant_id', 'status', 'verified_at']);
        });

        Schema::create('operations_audit_receipts', function (Blueprint $table): void {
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

        Schema::create('operations_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->string('source_system', 80);
            $table->char('source_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedInteger('service_snapshot_count');
            $table->unsignedInteger('queue_snapshot_count');
            $table->unsignedInteger('incident_count');
            $table->unsignedInteger('incident_event_count');
            $table->unsignedInteger('action_request_count');
            $table->unsignedInteger('restore_verification_count');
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
                'operations_service_health_snapshots',
                'operations_queue_health_snapshots',
                'operations_incidents',
                'operations_incident_events',
                'operations_action_requests',
                'operations_restore_verifications',
                'operations_audit_receipts',
                'operations_reconciliation_runs',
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
        Schema::dropIfExists('operations_reconciliation_runs');
        Schema::dropIfExists('operations_audit_receipts');
        Schema::dropIfExists('operations_restore_verifications');
        Schema::dropIfExists('operations_action_requests');
        Schema::dropIfExists('operations_incident_events');
        Schema::dropIfExists('operations_incidents');
        Schema::dropIfExists('operations_queue_health_snapshots');
        Schema::dropIfExists('operations_service_health_snapshots');
    }
};
