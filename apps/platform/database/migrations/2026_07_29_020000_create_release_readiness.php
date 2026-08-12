<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_migration_rehearsals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('rehearsal_key', 180);
            $table->string('source_system', 80);
            $table->string('source_checksum', 64);
            $table->string('mapping_version', 48);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedSmallInteger('control_count');
            $table->unsignedSmallInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count')->default(0);
            $table->string('report_checksum', 64);
            $table->string('rollback_checkpoint_checksum', 64);
            $table->string('prepared_by_hash', 64);
            $table->string('status', 32)->default('recorded')->index();
            $table->timestampTz('rehearsed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'rehearsal_key']);
        });

        Schema::create('release_migration_control_totals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('release_migration_rehearsal_id')->constrained()->cascadeOnDelete();
            $table->string('control_key', 180);
            $table->string('control_type', 48)->index();
            $table->bigInteger('source_value');
            $table->bigInteger('target_value');
            $table->string('evidence_checksum', 64);
            $table->string('status', 24);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'release_migration_rehearsal_id', 'control_key']);
        });

        Schema::create('release_evidence_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('run_key', 180);
            $table->string('evidence_type', 48)->index();
            $table->string('environment', 32);
            $table->unsignedInteger('scenario_count');
            $table->unsignedInteger('passed_scenario_count');
            $table->unsignedInteger('critical_failure_count')->default(0);
            $table->unsignedInteger('foreign_tenant_access_count')->default(0);
            $table->unsignedInteger('p95_latency_ms')->nullable();
            $table->string('result_checksum', 64);
            $table->string('executed_by_hash', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('executed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key']);
        });

        Schema::create('release_restore_drills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('drill_key', 180);
            $table->string('backup_checksum', 64);
            $table->string('restore_environment_hash', 64);
            $table->unsignedInteger('measured_rpo_seconds');
            $table->unsignedInteger('measured_rto_seconds');
            $table->boolean('control_totals_match');
            $table->string('verification_checksum', 64);
            $table->string('executed_by_hash', 64);
            $table->string('verified_by_hash', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('restored_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'drill_key']);
        });

        Schema::create('release_uat_signoffs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('signoff_key', 180);
            $table->string('cohort', 64)->index();
            $table->unsignedSmallInteger('journey_count');
            $table->unsignedSmallInteger('passed_journey_count');
            $table->unsignedInteger('blocking_defect_count')->default(0);
            $table->string('evidence_checksum', 64);
            $table->string('signed_by_hash', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('signed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'signoff_key']);
            $table->unique(['tenant_id', 'cohort']);
        });

        Schema::create('release_candidates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('release_migration_rehearsal_id')->constrained()->restrictOnDelete();
            $table->string('candidate_key', 180);
            $table->string('version', 48);
            $table->string('source_checksum', 64);
            $table->string('artifact_checksum', 64);
            $table->string('sbom_checksum', 64);
            $table->string('provenance_checksum', 64);
            $table->string('evidence_manifest_checksum', 64);
            $table->string('prepared_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('quarantined')->index();
            $table->timestampTz('evidence_expires_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'candidate_key']);
        });

        Schema::create('release_cutover_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('release_candidate_id')->constrained()->restrictOnDelete();
            $table->string('plan_key', 180);
            $table->string('timezone', 64);
            $table->timestampTz('scheduled_at');
            $table->unsignedSmallInteger('read_only_window_minutes');
            $table->string('pre_cutover_checkpoint_checksum', 64);
            $table->string('rollback_plan_checksum', 64);
            $table->string('prepared_by_hash', 64);
            $table->string('status', 24)->default('draft')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_key']);
        });

        Schema::create('release_cutover_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('release_cutover_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('step_key', 120);
            $table->string('step_type', 48);
            $table->string('command_checksum', 64);
            $table->string('rollback_trigger', 180)->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'release_cutover_plan_id', 'sequence']);
            $table->unique(['tenant_id', 'release_cutover_plan_id', 'step_key']);
        });

        Schema::create('release_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('release_candidate_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('release_cutover_plan_id')->constrained()->restrictOnDelete();
            $table->string('decision_key', 180);
            $table->string('decision', 24)->index();
            $table->string('reason_code', 64);
            $table->string('evidence_checksum', 64);
            $table->string('decided_by_hash', 64);
            $table->string('status', 24)->index();
            $table->timestampTz('decided_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'decision_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tenantTables() as $table) {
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
        foreach (array_reverse($this->tenantTables()) as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'release_migration_rehearsals',
            'release_migration_control_totals',
            'release_evidence_runs',
            'release_restore_drills',
            'release_uat_signoffs',
            'release_candidates',
            'release_cutover_plans',
            'release_cutover_steps',
            'release_decisions',
        ];
    }
};
