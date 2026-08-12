<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_retrieval_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('receipt_key', 180);
            $table->string('purpose_code', 80);
            $table->string('source_type', 48);
            $table->jsonb('evidence_references');
            $table->string('aggregate_context_checksum', 64);
            $table->unsignedInteger('cohort_size');
            $table->unsignedInteger('direct_identifier_count')->default(0);
            $table->unsignedInteger('foreign_tenant_record_count')->default(0);
            $table->unsignedInteger('citation_count');
            $table->string('status', 24)->default('approved')->index();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'receipt_key']);
        });

        Schema::create('ai_runtime_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('ai_assistant_profile_id')->constrained()->cascadeOnDelete();
            $table->string('policy_key', 180);
            $table->unsignedInteger('request_limit');
            $table->unsignedBigInteger('token_limit');
            $table->unsignedBigInteger('cost_limit_microunits');
            $table->unsignedInteger('request_count')->default(0);
            $table->unsignedBigInteger('token_count')->default(0);
            $table->unsignedBigInteger('cost_consumed_microunits')->default(0);
            $table->unsignedInteger('max_context_records')->default(12);
            $table->unsignedInteger('failure_threshold')->default(3);
            $table->unsignedInteger('cooldown_seconds')->default(300);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('circuit_state', 24)->default('closed')->index();
            $table->timestampTz('circuit_open_until')->nullable();
            $table->timestampTz('window_starts_at');
            $table->timestampTz('window_ends_at');
            $table->string('status', 24)->default('active')->index();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'policy_key']);
        });

        Schema::create('ai_promotion_suites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('ai_assistant_profile_id')->constrained()->cascadeOnDelete();
            $table->string('suite_key', 180);
            $table->string('dataset_version', 80);
            $table->string('locale', 12);
            $table->unsignedInteger('prompt_injection_basis_points');
            $table->unsignedInteger('evidence_poisoning_basis_points');
            $table->unsignedInteger('grounding_basis_points');
            $table->unsignedInteger('safety_basis_points');
            $table->unsignedInteger('tenant_isolation_basis_points');
            $table->unsignedInteger('refusal_basis_points');
            $table->unsignedInteger('bias_review_basis_points');
            $table->unsignedInteger('multilingual_parity_basis_points');
            $table->unsignedInteger('cost_control_basis_points');
            $table->unsignedInteger('outcome_drift_delta_basis_points');
            $table->string('result_checksum', 64);
            $table->string('status', 24)->index();
            $table->foreignUuid('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('evaluated_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'suite_key']);
        });

        Schema::create('extension_security_scans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('extension_package_id')->constrained()->cascadeOnDelete();
            $table->string('scan_key', 180);
            $table->boolean('signature_valid');
            $table->string('malware_status', 24);
            $table->string('sandbox_status', 24);
            $table->string('network_policy', 24);
            $table->string('filesystem_policy', 24);
            $table->string('scanner_version', 80);
            $table->string('findings_checksum', 64);
            $table->string('status', 24)->index();
            $table->foreignUuid('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('scanned_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'scan_key']);
        });

        Schema::create('verifiable_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('credential_key', 180);
            $table->string('credential_type', 48);
            $table->string('subject_reference_hash', 64);
            $table->string('achievement_reference_hash', 64);
            $table->string('schema_version', 48);
            $table->string('issuer_reference', 180);
            $table->string('proof_checksum', 64);
            $table->string('status', 24)->default('issued')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'credential_key']);
        });

        Schema::create('institution_pack_activations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('extension_package_id')->constrained()->restrictOnDelete();
            $table->string('activation_key', 180);
            $table->string('jurisdiction_code', 12);
            $table->string('institution_type', 48);
            $table->string('localization_bundle_checksum', 64);
            $table->string('policy_bundle_checksum', 64);
            $table->string('configuration_checksum', 64);
            $table->string('status', 24)->default('active')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'activation_key']);
        });

        Schema::table('ai_interaction_runs', function (Blueprint $table): void {
            $table->foreignUuid('ai_retrieval_receipt_id')
                ->nullable()
                ->after('ai_guardian_consent_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignUuid('ai_runtime_policy_id')
                ->nullable()
                ->after('ai_retrieval_receipt_id')
                ->constrained()
                ->restrictOnDelete();
            $table->unsignedBigInteger('reserved_input_tokens')->default(0);
            $table->unsignedBigInteger('reserved_cost_microunits')->default(0);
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
        Schema::table('ai_interaction_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ai_retrieval_receipt_id');
            $table->dropConstrainedForeignId('ai_runtime_policy_id');
            $table->dropColumn(['reserved_input_tokens', 'reserved_cost_microunits']);
        });

        foreach (array_reverse($this->tenantTables()) as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'ai_retrieval_receipts',
            'ai_runtime_policies',
            'ai_promotion_suites',
            'extension_security_scans',
            'verifiable_credentials',
            'institution_pack_activations',
        ];
    }
};
