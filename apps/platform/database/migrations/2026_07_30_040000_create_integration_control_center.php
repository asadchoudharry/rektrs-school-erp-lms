<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_integration_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('profile_key_hash', 64);
            $table->string('provider_code', 64);
            $table->string('category', 40);
            $table->string('environment', 24);
            $table->unsignedInteger('version');
            $table->jsonb('capability_codes');
            $table->char('endpoint_origin_hash', 64);
            $table->char('configuration_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->string('status', 28)->index();
            $table->timestampTz('active_from')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'profile_key_hash']);
            $table->unique(['tenant_id', 'provider_code', 'environment', 'version']);
            $table->index(['tenant_id', 'category', 'status']);
        });

        Schema::create('tenant_integration_secret_references', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('profile_id')->constrained('tenant_integration_profiles')->restrictOnDelete();
            $table->char('rotation_key_hash', 64);
            $table->string('secret_reference', 180);
            $table->char('secret_fingerprint_hash', 64);
            $table->unsignedInteger('version');
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->char('rotation_evidence_checksum', 64);
            $table->timestampTz('activated_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'rotation_key_hash']);
            $table->unique(['tenant_id', 'profile_id', 'version']);
            $table->index(['tenant_id', 'profile_id', 'status', 'expires_at']);
        });

        Schema::create('tenant_integration_service_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('profile_id')->constrained('tenant_integration_profiles')->restrictOnDelete();
            $table->char('account_key_hash', 64);
            $table->char('subject_reference_hash', 64);
            $table->jsonb('scope_codes');
            $table->char('credential_fingerprint_hash', 64);
            $table->string('credential_secret_reference', 180);
            $table->unsignedInteger('rate_limit_per_minute');
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'account_key_hash']);
            $table->index(['tenant_id', 'profile_id', 'status', 'expires_at']);
        });

        Schema::create('tenant_integration_webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('profile_id')->constrained('tenant_integration_profiles')->restrictOnDelete();
            $table->char('provider_event_hash', 64);
            $table->string('event_type', 100);
            $table->char('payload_checksum', 64);
            $table->char('signature_fingerprint_hash', 64);
            $table->boolean('signature_valid');
            $table->boolean('timestamp_fresh');
            $table->string('quarantine_reason_code', 64)->nullable();
            $table->string('status', 28)->index();
            $table->unsignedInteger('replay_count')->default(0);
            $table->timestampTz('provider_occurred_at');
            $table->timestampTz('received_at');
            $table->timestampTz('released_at')->nullable();
            $table->char('released_by_hash', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'profile_id', 'provider_event_hash']);
            $table->index(['tenant_id', 'profile_id', 'status', 'received_at']);
        });

        Schema::create('tenant_integration_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('profile_id')->constrained('tenant_integration_profiles')->restrictOnDelete();
            $table->char('delivery_key_hash', 64);
            $table->string('operation_code', 100);
            $table->char('request_checksum', 64);
            $table->unsignedInteger('attempt_number');
            $table->string('status', 24)->index();
            $table->unsignedSmallInteger('response_status_code')->nullable();
            $table->char('response_fingerprint_hash', 64)->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('attempted_at');
            $table->timestampTz('next_retry_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'delivery_key_hash', 'attempt_number']);
            $table->index(['tenant_id', 'profile_id', 'status', 'next_retry_at']);
        });

        Schema::create('tenant_integration_health_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('profile_id')->constrained('tenant_integration_profiles')->restrictOnDelete();
            $table->char('probe_key_hash', 64);
            $table->string('probe_type', 48);
            $table->string('result', 24)->index();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->char('evidence_checksum', 64);
            $table->timestampTz('checked_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'probe_key_hash']);
            $table->index(['tenant_id', 'profile_id', 'checked_at']);
        });

        Schema::create('tenant_integration_rate_limit_windows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('profile_id')->constrained('tenant_integration_profiles')->restrictOnDelete();
            $table->char('subject_reference_hash', 64);
            $table->string('operation_code', 100);
            $table->timestampTz('window_started_at');
            $table->timestampTz('window_ends_at');
            $table->unsignedInteger('limit_count');
            $table->unsignedInteger('consumed_count')->default(0);
            $table->timestampTz('updated_at');
            $table->unique(['tenant_id', 'profile_id', 'subject_reference_hash', 'operation_code', 'window_started_at'], 'integration_rate_window_unique');
            $table->index(['tenant_id', 'profile_id', 'window_ends_at']);
        });

        Schema::create('tenant_integration_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->unsignedBigInteger('profile_count');
            $table->unsignedBigInteger('active_profile_count');
            $table->unsignedBigInteger('secret_reference_count');
            $table->unsignedBigInteger('service_account_count');
            $table->unsignedBigInteger('webhook_event_count');
            $table->unsignedBigInteger('delivery_attempt_count');
            $table->unsignedBigInteger('health_check_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedBigInteger('blocking_item_count');
            $table->char('profile_control_checksum', 64);
            $table->char('event_control_checksum', 64);
            $table->char('delivery_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('reconciled_by_hash', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
            $table->index(['tenant_id', 'status', 'reconciled_at']);
        });

        Schema::create('tenant_integration_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->string('aggregate_type', 64);
            $table->uuid('aggregate_id');
            $table->char('actor_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id', 'occurred_at'], 'integration_audit_lookup');
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'tenant_integration_profiles',
                'tenant_integration_secret_references',
                'tenant_integration_service_accounts',
                'tenant_integration_webhook_events',
                'tenant_integration_delivery_attempts',
                'tenant_integration_health_checks',
                'tenant_integration_rate_limit_windows',
                'tenant_integration_reconciliations',
                'tenant_integration_audit_receipts',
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
        Schema::dropIfExists('tenant_integration_audit_receipts');
        Schema::dropIfExists('tenant_integration_reconciliations');
        Schema::dropIfExists('tenant_integration_rate_limit_windows');
        Schema::dropIfExists('tenant_integration_health_checks');
        Schema::dropIfExists('tenant_integration_delivery_attempts');
        Schema::dropIfExists('tenant_integration_webhook_events');
        Schema::dropIfExists('tenant_integration_service_accounts');
        Schema::dropIfExists('tenant_integration_secret_references');
        Schema::dropIfExists('tenant_integration_profiles');
    }
};
