<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_addon_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('source_key_hash', 64);
            $table->string('bundle_checksum', 64);
            $table->string('license_evidence_checksum', 64);
            $table->unsignedSmallInteger('module_count');
            $table->string('recorded_by_hash', 64);
            $table->string('status', 24)->default('quarantined');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'source_key_hash']);
            $table->unique(['tenant_id', 'bundle_checksum']);
        });

        Schema::create('legacy_addon_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_source_id');
            $table->string('addon_code', 64);
            $table->string('version', 32);
            $table->string('archive_checksum', 64);
            $table->string('manifest_checksum', 64);
            $table->unsignedInteger('file_count');
            $table->string('status', 24)->default('verified');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'addon_code', 'version']);
            $table->foreign('legacy_addon_source_id')->references('id')->on('legacy_addon_sources')->restrictOnDelete();
        });

        Schema::create('legacy_addon_compatibility_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_version_id');
            $table->string('profile_key_hash', 64);
            $table->string('legacy_platform_version', 32);
            $table->string('target_release', 48);
            $table->string('database_contract_checksum', 64);
            $table->string('route_contract_checksum', 64);
            $table->string('permission_contract_checksum', 64);
            $table->string('dependency_contract_checksum', 64);
            $table->string('prepared_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('pending_approval');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'profile_key_hash']);
            $table->foreign('legacy_addon_version_id')->references('id')->on('legacy_addon_versions')->restrictOnDelete();
        });

        Schema::create('legacy_addon_capability_mappings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_version_id');
            $table->string('mapping_key_hash', 64);
            $table->string('legacy_capability_code', 96);
            $table->string('target_bounded_context', 96);
            $table->string('target_capability_code', 120);
            $table->string('mapping_checksum', 64);
            $table->string('decision', 24);
            $table->string('recorded_by_hash', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'mapping_key_hash']);
            $table->unique(['tenant_id', 'legacy_addon_version_id', 'legacy_capability_code']);
            $table->foreign('legacy_addon_version_id')->references('id')->on('legacy_addon_versions')->restrictOnDelete();
        });

        Schema::create('legacy_addon_conflict_findings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_version_id');
            $table->string('finding_key_hash', 64);
            $table->string('conflict_type', 48);
            $table->string('severity', 24);
            $table->string('target_reference_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->string('remediation_checksum', 64)->nullable();
            $table->string('status', 24)->default('open');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'finding_key_hash']);
            $table->foreign('legacy_addon_version_id')->references('id')->on('legacy_addon_versions')->restrictOnDelete();
        });

        Schema::create('legacy_addon_activation_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_compatibility_profile_id');
            $table->string('request_key_hash', 64);
            $table->string('scope_checksum', 64);
            $table->string('impact_preview_checksum', 64);
            $table->string('rollback_plan_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->unsignedInteger('blocking_finding_count')->default(0);
            $table->string('status', 24)->default('pending_approval');
            $table->timestampTz('evidence_expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->foreign('legacy_addon_compatibility_profile_id')->references('id')->on('legacy_addon_compatibility_profiles')->restrictOnDelete();
        });

        Schema::create('legacy_addon_activation_approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_activation_request_id');
            $table->string('decision', 24);
            $table->string('evidence_checksum', 64);
            $table->string('decided_by_hash', 64);
            $table->timestampTz('decided_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'legacy_addon_activation_request_id']);
            $table->foreign('legacy_addon_activation_request_id')->references('id')->on('legacy_addon_activation_requests')->restrictOnDelete();
        });

        Schema::create('legacy_addon_upgrade_rehearsals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_activation_request_id');
            $table->string('rehearsal_key_hash', 64);
            $table->string('source_snapshot_checksum', 64);
            $table->string('target_snapshot_checksum', 64);
            $table->string('migration_plan_checksum', 64);
            $table->string('rollback_checkpoint_checksum', 64);
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('executed_by_hash', 64);
            $table->string('status', 24);
            $table->timestampTz('executed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'rehearsal_key_hash']);
            $table->foreign('legacy_addon_activation_request_id')->references('id')->on('legacy_addon_activation_requests')->restrictOnDelete();
        });

        Schema::create('legacy_addon_installations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_activation_request_id');
            $table->string('installation_key_hash', 64);
            $table->string('target_release', 48);
            $table->string('configuration_checksum', 64);
            $table->string('installed_by_hash', 64);
            $table->string('status', 24)->default('quarantined');
            $table->timestampTz('installed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'installation_key_hash']);
            $table->foreign('legacy_addon_activation_request_id')->references('id')->on('legacy_addon_activation_requests')->restrictOnDelete();
        });

        Schema::create('legacy_addon_runtime_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_installation_id');
            $table->string('evidence_key_hash', 64);
            $table->string('environment', 24);
            $table->unsignedInteger('scenario_count');
            $table->unsignedInteger('passed_scenario_count');
            $table->unsignedInteger('foreign_tenant_access_count')->default(0);
            $table->string('evidence_checksum', 64);
            $table->string('verified_by_hash', 64);
            $table->string('status', 24);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'evidence_key_hash']);
            $table->foreign('legacy_addon_installation_id')->references('id')->on('legacy_addon_installations')->restrictOnDelete();
        });

        Schema::create('legacy_addon_rollback_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('legacy_addon_installation_id');
            $table->string('receipt_key_hash', 64);
            $table->string('checkpoint_checksum', 64);
            $table->string('result_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64);
            $table->string('status', 24);
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'receipt_key_hash']);
            $table->foreign('legacy_addon_installation_id')->references('id')->on('legacy_addon_installations')->restrictOnDelete();
        });

        Schema::create('legacy_addon_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reconciliation_key_hash', 64);
            $table->string('snapshot_checksum', 64);
            $table->unsignedInteger('authorized_addon_count');
            $table->unsignedInteger('version_count');
            $table->unsignedInteger('mapping_count');
            $table->unsignedInteger('profile_count');
            $table->unsignedInteger('rehearsal_count');
            $table->unsignedInteger('installation_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('verified_by_hash', 64);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('legacy_addon_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('event_code', 96);
            $table->string('aggregate_type', 48);
            $table->uuid('aggregate_id');
            $table->string('actor_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        foreach ($this->tenantTables() as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY {$table}_tenant_isolation ON {$table}
                USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)
                WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)",
            );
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
            'legacy_addon_sources',
            'legacy_addon_versions',
            'legacy_addon_compatibility_profiles',
            'legacy_addon_capability_mappings',
            'legacy_addon_conflict_findings',
            'legacy_addon_activation_requests',
            'legacy_addon_activation_approvals',
            'legacy_addon_upgrade_rehearsals',
            'legacy_addon_installations',
            'legacy_addon_runtime_evidence',
            'legacy_addon_rollback_receipts',
            'legacy_addon_reconciliations',
            'legacy_addon_audit_receipts',
        ];
    }
};
