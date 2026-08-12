<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_configuration_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('set_key_hash', 64);
            $table->string('domain_code', 64);
            $table->string('scope_type', 24);
            $table->uuid('scope_id')->nullable();
            $table->string('schema_version', 32);
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'set_key_hash']);
            $table->index(['tenant_id', 'domain_code', 'scope_type', 'status']);
        });

        Schema::create('tenant_configuration_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('configuration_set_id')->constrained('tenant_configuration_sets')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->jsonb('configuration_json');
            $table->char('configuration_checksum', 64);
            $table->char('schema_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('impact_checksum', 64)->nullable();
            $table->string('status', 28)->index();
            $table->timestampTz('effective_from')->nullable();
            $table->timestampTz('effective_until')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'configuration_set_id', 'version']);
            $table->unique(['tenant_id', 'configuration_checksum']);
        });

        Schema::create('tenant_configuration_scope_overrides', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('configuration_version_id')->constrained('tenant_configuration_versions')->restrictOnDelete();
            $table->string('scope_type', 24);
            $table->uuid('scope_id');
            $table->unsignedInteger('expected_version');
            $table->jsonb('override_json');
            $table->char('override_checksum', 64);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64);
            $table->timestampTz('effective_from');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'configuration_version_id', 'scope_type', 'scope_id']);
        });

        Schema::create('tenant_reference_catalogs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('catalog_key_hash', 64);
            $table->string('catalog_code', 64);
            $table->unsignedInteger('version');
            $table->char('schema_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'catalog_key_hash']);
            $table->unique(['tenant_id', 'catalog_code', 'version']);
        });

        Schema::create('tenant_reference_values', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('catalog_id')->constrained('tenant_reference_catalogs')->restrictOnDelete();
            $table->string('value_code', 80);
            $table->jsonb('localized_labels');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('selectable')->default(true);
            $table->char('value_checksum', 64);
            $table->timestampTz('effective_from');
            $table->timestampTz('effective_until')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'catalog_id', 'value_code']);
        });

        Schema::create('tenant_number_sequences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('sequence_key_hash', 64);
            $table->string('sequence_code', 64);
            $table->string('scope_type', 24);
            $table->uuid('scope_id')->nullable();
            $table->string('reset_policy', 24);
            $table->string('format_pattern', 120);
            $table->unsignedBigInteger('next_value');
            $table->unsignedTinyInteger('padding_width')->default(6);
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'sequence_key_hash']);
            $table->unique(['tenant_id', 'sequence_code', 'scope_type', 'scope_id']);
        });

        Schema::create('tenant_number_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sequence_id')->constrained('tenant_number_sequences')->restrictOnDelete();
            $table->char('allocation_key_hash', 64);
            $table->uuid('aggregate_id');
            $table->string('period_key', 24);
            $table->unsignedBigInteger('allocated_value');
            $table->string('rendered_number', 180);
            $table->char('allocation_checksum', 64);
            $table->timestampTz('allocated_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'allocation_key_hash']);
            $table->unique(['tenant_id', 'sequence_id', 'period_key', 'allocated_value']);
            $table->unique(['tenant_id', 'sequence_id', 'rendered_number']);
        });

        Schema::create('tenant_configuration_drift_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('probe_key_hash', 64);
            $table->foreignUuid('configuration_version_id')->constrained('tenant_configuration_versions')->restrictOnDelete();
            $table->string('environment', 24);
            $table->char('expected_checksum', 64);
            $table->char('observed_checksum', 64);
            $table->string('status', 24)->index();
            $table->char('evidence_checksum', 64);
            $table->timestampTz('observed_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'probe_key_hash']);
        });

        Schema::create('tenant_configuration_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('run_key_hash', 64);
            $table->unsignedInteger('configuration_set_count');
            $table->unsignedInteger('published_version_count');
            $table->unsignedInteger('reference_value_count');
            $table->unsignedInteger('sequence_count');
            $table->unsignedInteger('allocation_count');
            $table->unsignedInteger('drift_receipt_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->char('configuration_control_checksum', 64);
            $table->char('reference_control_checksum', 64);
            $table->char('sequence_control_checksum', 64);
            $table->char('report_checksum', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key_hash']);
        });

        Schema::create('tenant_configuration_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_code', 100);
            $table->string('aggregate_type', 48);
            $table->uuid('aggregate_id');
            $table->char('actor_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        $tables = [
            'tenant_configuration_sets',
            'tenant_configuration_versions',
            'tenant_configuration_scope_overrides',
            'tenant_reference_catalogs',
            'tenant_reference_values',
            'tenant_number_sequences',
            'tenant_number_allocations',
            'tenant_configuration_drift_receipts',
            'tenant_configuration_reconciliations',
            'tenant_configuration_audit_receipts',
        ];

        foreach ($tables as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY {$table}_tenant_isolation ON {$table}
                 USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)
                 WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)",
            );
        }
    }

    public function down(): void
    {
        foreach ([
            'tenant_configuration_audit_receipts',
            'tenant_configuration_reconciliations',
            'tenant_configuration_drift_receipts',
            'tenant_number_allocations',
            'tenant_number_sequences',
            'tenant_reference_values',
            'tenant_reference_catalogs',
            'tenant_configuration_scope_overrides',
            'tenant_configuration_versions',
            'tenant_configuration_sets',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
