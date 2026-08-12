<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feature_entitlements', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1)->after('source');
            $table->uuid('policy_version_id')->nullable()->after('version');
            $table->timestampTz('override_expires_at')->nullable()->after('policy_version_id');
            $table->index(['tenant_id', 'feature_key', 'version']);
        });

        Schema::create('entitlement_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('policy_key', 180)->unique();
            $table->unsignedInteger('version');
            $table->string('status', 24)->index();
            $table->jsonb('features');
            $table->jsonb('quota_limits')->default('{}');
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('content_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['plan_id', 'version']);
            $table->index(['plan_id', 'status', 'effective_at']);
        });

        Schema::create('tenant_entitlement_override_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('request_key', 180);
            $table->string('feature_key', 120);
            $table->boolean('desired_enabled');
            $table->jsonb('desired_limits')->default('{}');
            $table->string('reason_code', 64);
            $table->unsignedInteger('expected_entitlement_version');
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('request_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'feature_key', 'status']);
        });

        Schema::create('tenant_usage_meter_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key', 120);
            $table->string('meter_key', 120);
            $table->char('event_key_hash', 64);
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('aggregate_quantity');
            $table->unsignedBigInteger('limit_quantity');
            $table->string('decision', 24)->index();
            $table->char('source_checksum', 64);
            $table->timestampTz('window_starts_at');
            $table->timestampTz('window_ends_at');
            $table->timestampTz('observed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'event_key_hash']);
            $table->index(['tenant_id', 'meter_key', 'window_starts_at', 'window_ends_at']);
        });

        Schema::create('tenant_feature_control_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('request_key', 180);
            $table->string('feature_key', 120);
            $table->string('control_type', 24);
            $table->string('desired_state', 16);
            $table->unsignedSmallInteger('allocation_basis_points')->default(10000);
            $table->char('cohort_rule_checksum', 64);
            $table->char('evidence_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('effective_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'feature_key', 'control_type', 'status']);
        });

        Schema::create('tenant_entitlement_evaluation_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key', 120);
            $table->string('meter_key', 120)->nullable();
            $table->char('subject_reference_hash', 64);
            $table->boolean('allowed');
            $table->string('reason_code', 64);
            $table->unsignedInteger('entitlement_version');
            $table->char('decision_checksum', 64);
            $table->timestampTz('evaluated_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'feature_key', 'evaluated_at']);
        });

        Schema::create('entitlement_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('run_key', 180);
            $table->string('source_system', 80);
            $table->char('source_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedInteger('policy_count');
            $table->unsignedInteger('override_count');
            $table->unsignedInteger('usage_event_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('evaluation_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('status', 24)->index();
            $table->char('report_checksum', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key']);
            $table->index(['tenant_id', 'status', 'reconciled_at']);
        });

        Schema::table('feature_entitlements', function (Blueprint $table): void {
            $table->foreign('policy_version_id')
                ->references('id')
                ->on('entitlement_policy_versions')
                ->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'tenant_entitlement_override_requests',
                'tenant_usage_meter_events',
                'tenant_feature_control_requests',
                'tenant_entitlement_evaluation_receipts',
                'entitlement_reconciliation_runs',
            ] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement(
                    "CREATE POLICY tenant_isolation ON {$table} ".
                    "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
                    "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
                );
            }

            DB::statement('ALTER TABLE feature_entitlements FORCE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_reconciliation_runs');
        Schema::dropIfExists('tenant_entitlement_evaluation_receipts');
        Schema::dropIfExists('tenant_feature_control_requests');
        Schema::dropIfExists('tenant_usage_meter_events');
        Schema::dropIfExists('tenant_entitlement_override_requests');

        Schema::table('feature_entitlements', function (Blueprint $table): void {
            $table->dropForeign(['policy_version_id']);
            $table->dropIndex(['tenant_id', 'feature_key', 'version']);
            $table->dropColumn(['version', 'policy_version_id', 'override_expires_at']);
        });

        Schema::dropIfExists('entitlement_policy_versions');
    }
};
