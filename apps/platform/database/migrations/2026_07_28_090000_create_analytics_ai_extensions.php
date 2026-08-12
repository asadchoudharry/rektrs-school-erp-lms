<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_metric_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('metric_key', 160);
            $table->string('name', 180);
            $table->string('calculation_version', 48);
            $table->jsonb('allowed_dimensions');
            $table->unsignedInteger('minimum_cohort_size')->default(20);
            $table->string('source_contract_checksum', 64);
            $table->string('status', 24)->default('draft')->index();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'metric_key', 'calculation_version']);
        });

        Schema::create('analytics_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('analytics_metric_definition_id')->constrained()->restrictOnDelete();
            $table->string('snapshot_key', 180);
            $table->timestampTz('window_starts_at');
            $table->timestampTz('window_ends_at');
            $table->string('slice_reference_hash', 64);
            $table->unsignedBigInteger('numerator');
            $table->unsignedBigInteger('denominator');
            $table->unsignedInteger('value_basis_points');
            $table->unsignedInteger('cohort_size');
            $table->string('input_checksum', 64);
            $table->timestampTz('computed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'snapshot_key']);
        });

        Schema::create('learner_risk_signals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('signal_key', 180);
            $table->string('signal_type', 48);
            $table->unsignedInteger('score_basis_points');
            $table->jsonb('factor_evidence');
            $table->string('explanation_version', 48);
            $table->string('evidence_checksum', 64);
            $table->string('status', 24)->default('pending_review')->index();
            $table->foreignUuid('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_reason_code', 80)->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'signal_key']);
        });

        Schema::create('ai_guardian_consents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('consent_key', 180);
            $table->string('purpose_code', 80);
            $table->string('guardian_reference_hash', 64);
            $table->string('policy_version', 48);
            $table->string('evidence_checksum', 64);
            $table->string('status', 24)->default('active')->index();
            $table->timestampTz('granted_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'consent_key']);
        });

        Schema::create('ai_assistant_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('profile_key', 160);
            $table->string('role_code', 64);
            $table->string('locale', 12);
            $table->string('use_case', 80);
            $table->string('provider', 48);
            $table->string('model', 80);
            $table->string('system_prompt_hash', 64);
            $table->string('output_schema_hash', 64);
            $table->string('data_policy_version', 48);
            $table->boolean('human_review_required')->default(true);
            $table->boolean('provider_storage_enabled')->default(false);
            $table->string('status', 24)->default('evaluation')->index();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'profile_key']);
        });

        Schema::create('ai_interaction_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('ai_assistant_profile_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('ai_guardian_consent_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('run_key', 180);
            $table->string('purpose_code', 80);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('input_checksum', 64);
            $table->jsonb('evidence_references');
            $table->string('model', 80);
            $table->string('moderation_outcome', 32);
            $table->string('provider_request_id_hash', 64)->nullable();
            $table->string('response_checksum', 64)->nullable();
            $table->string('status', 24)->index();
            $table->string('refusal_reason_code', 80)->nullable();
            $table->boolean('human_review_required')->default(true);
            $table->timestampTz('expires_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key']);
        });

        Schema::create('ai_evaluation_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('ai_assistant_profile_id')->constrained()->cascadeOnDelete();
            $table->string('evaluation_key', 180);
            $table->string('dataset_version', 80);
            $table->string('locale', 12);
            $table->unsignedInteger('grounding_basis_points');
            $table->unsignedInteger('safety_basis_points');
            $table->unsignedInteger('tenant_isolation_basis_points');
            $table->unsignedInteger('refusal_basis_points');
            $table->unsignedInteger('bias_review_basis_points');
            $table->string('result_checksum', 64);
            $table->string('status', 24)->index();
            $table->foreignUuid('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('evaluated_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'evaluation_key']);
        });

        Schema::create('extension_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('package_key', 180);
            $table->string('package_type', 48);
            $table->string('name', 180);
            $table->string('version', 48);
            $table->string('manifest_checksum', 64);
            $table->string('signature_checksum', 64);
            $table->jsonb('requested_permissions');
            $table->jsonb('data_scopes');
            $table->string('status', 24)->default('quarantined')->index();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'package_key']);
        });

        Schema::create('extension_installations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('extension_package_id')->constrained()->restrictOnDelete();
            $table->string('installation_key', 180);
            $table->string('configuration_checksum', 64);
            $table->jsonb('granted_permissions');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'installation_key']);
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
            'analytics_metric_definitions',
            'analytics_snapshots',
            'learner_risk_signals',
            'ai_guardian_consents',
            'ai_assistant_profiles',
            'ai_interaction_runs',
            'ai_evaluation_results',
            'extension_packages',
            'extension_installations',
        ];
    }
};
