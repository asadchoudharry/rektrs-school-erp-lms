<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_onboarding_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('onboarding_key', 180);
            $table->string('status', 24)->index();
            $table->jsonb('required_steps');
            $table->unsignedSmallInteger('completed_step_count')->default(0);
            $table->unsignedSmallInteger('blocking_item_count')->default(0);
            $table->char('configuration_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('activation_requested_by_hash', 64)->nullable();
            $table->char('activated_by_hash', 64)->nullable();
            $table->char('activation_evidence_checksum', 64)->nullable();
            $table->timestampTz('activation_requested_at')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampsTz();
            $table->unique('tenant_id');
            $table->unique('onboarding_key');
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('tenant_onboarding_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenant_onboarding_run_id')->constrained('tenant_onboarding_runs')->cascadeOnDelete();
            $table->string('step_key', 64);
            $table->string('status', 24)->index();
            $table->char('evidence_checksum', 64);
            $table->string('template_version', 48)->nullable();
            $table->jsonb('evidence_summary')->nullable();
            $table->char('completed_by_hash', 64);
            $table->timestampTz('completed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_onboarding_run_id', 'step_key']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('tenant_import_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenant_onboarding_run_id')->constrained('tenant_onboarding_runs')->cascadeOnDelete();
            $table->string('import_key', 180);
            $table->string('source_system', 80);
            $table->string('template_version', 48);
            $table->jsonb('selected_domains');
            $table->string('status', 24)->index();
            $table->char('source_checksum', 64);
            $table->char('mapping_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedInteger('blocking_item_count')->default(0);
            $table->char('report_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('reviewed_by_hash', 64)->nullable();
            $table->char('review_evidence_checksum', 64)->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'import_key']);
            $table->index(['tenant_id', 'tenant_onboarding_run_id', 'status']);
        });

        Schema::create('tenant_activation_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenant_onboarding_run_id')->constrained('tenant_onboarding_runs')->cascadeOnDelete();
            $table->string('request_key', 180);
            $table->string('status', 24)->index();
            $table->char('readiness_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('requested_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'tenant_onboarding_run_id', 'status']);
        });

        Schema::create('tenant_onboarding_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('run_key', 180);
            $table->string('source_system', 80);
            $table->string('status', 24)->index();
            $table->char('source_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedSmallInteger('required_step_count');
            $table->unsignedSmallInteger('completed_step_count');
            $table->unsignedInteger('blocking_item_count');
            $table->char('report_checksum', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key']);
            $table->index(['tenant_id', 'status', 'reconciled_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'tenant_onboarding_runs',
                'tenant_onboarding_steps',
                'tenant_import_plans',
                'tenant_activation_requests',
                'tenant_onboarding_reconciliation_runs',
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
        Schema::dropIfExists('tenant_onboarding_reconciliation_runs');
        Schema::dropIfExists('tenant_activation_requests');
        Schema::dropIfExists('tenant_import_plans');
        Schema::dropIfExists('tenant_onboarding_steps');
        Schema::dropIfExists('tenant_onboarding_runs');
    }
};
