<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_deep_link_handoffs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('handoff_key', 180);
            $table->string('route_name', 80)->index();
            $table->string('subject_reference_hash', 64);
            $table->string('request_checksum', 64);
            $table->string('server_event_hash', 64)->nullable();
            $table->string('truth_source', 32)->default('server_pending');
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'handoff_key']);
        });

        Schema::create('mobile_media_uploads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('upload_key', 180);
            $table->string('owner_reference_hash', 64);
            $table->string('purpose', 64)->index();
            $table->string('mime_type', 80);
            $table->unsignedBigInteger('byte_size');
            $table->string('content_checksum', 64);
            $table->string('storage_reference', 240);
            $table->string('scan_status', 24)->default('pending')->index();
            $table->string('status', 24)->default('quarantined')->index();
            $table->timestampTz('expires_at');
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'upload_key']);
            $table->unique(['tenant_id', 'content_checksum', 'purpose']);
        });

        Schema::create('mobile_background_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('job_key', 180);
            $table->string('idempotency_key', 180);
            $table->string('task_type', 80)->index();
            $table->string('payload_checksum', 64);
            $table->string('network_constraint', 24)->default('connected');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->string('status', 24)->default('queued')->index();
            $table->timestampTz('scheduled_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'job_key']);
            $table->unique(['tenant_id', 'idempotency_key']);
        });

        Schema::create('mobile_journey_acceptances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('journey_key', 180);
            $table->string('journey_group', 64)->index();
            $table->string('role_scope', 32);
            $table->unsignedSmallInteger('legacy_screen_count');
            $table->unsignedSmallInteger('api_operation_count');
            $table->string('offline_policy', 32);
            $table->jsonb('locales');
            $table->string('accessibility_status', 32);
            $table->string('evidence_checksum', 64);
            $table->string('status', 32)->default('source_accepted')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'journey_key']);
        });

        Schema::create('mobile_release_artifacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('artifact_key', 180);
            $table->string('platform', 24)->index();
            $table->string('build_version', 48);
            $table->string('source_checksum', 64);
            $table->string('signing_identity_hash', 64)->nullable();
            $table->string('privacy_manifest_checksum', 64);
            $table->string('sbom_checksum', 64);
            $table->string('accessibility_report_checksum', 64);
            $table->string('prepared_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('quarantined')->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'artifact_key']);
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
            'mobile_deep_link_handoffs',
            'mobile_media_uploads',
            'mobile_background_jobs',
            'mobile_journey_acceptances',
            'mobile_release_artifacts',
        ];
    }
};
