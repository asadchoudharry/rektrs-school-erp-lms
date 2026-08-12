<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_artifacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('artifact_key', 180);
            $table->string('purpose', 64);
            $table->string('storage_disk', 48);
            $table->string('storage_path', 500);
            $table->string('content_checksum', 64);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('retention_class', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('expires_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'artifact_key']);
            $table->index(['tenant_id', 'retention_class', 'expires_at']);
        });

        Schema::create('lms_interoperability_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learning_artifact_id')->constrained()->restrictOnDelete();
            $table->string('package_key', 180);
            $table->string('standard', 32);
            $table->string('standard_version', 32);
            $table->string('manifest_checksum', 64);
            $table->jsonb('launch_metadata')->default('{}');
            $table->jsonb('validation_evidence')->default('{}');
            $table->string('status', 24)->default('validating')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'package_key']);
        });

        Schema::create('lms_xapi_statements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('statement_key', 180);
            $table->string('actor_reference_hash', 64);
            $table->string('verb_iri', 500);
            $table->string('object_iri_hash', 64);
            $table->string('statement_checksum', 64);
            $table->unsignedInteger('score_basis_points')->nullable();
            $table->boolean('completion')->nullable();
            $table->boolean('success')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('received_at');
            $table->jsonb('extensions')->default('{}');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'statement_key']);
        });

        Schema::create('lms_lti_tool_registrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('tool_key', 120);
            $table->string('issuer', 500);
            $table->string('client_id', 180);
            $table->string('deployment_id_hash', 64);
            $table->string('oidc_auth_url', 500);
            $table->string('jwks_url', 500);
            $table->string('token_url', 500);
            $table->string('secret_reference', 180);
            $table->jsonb('scopes')->default('[]');
            $table->string('status', 24)->default('disabled')->index();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'tool_key']);
        });

        Schema::create('lms_lti_launches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_lti_tool_registration_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('launch_key', 180);
            $table->string('nonce_hash', 64);
            $table->string('state_hash', 64);
            $table->string('subject_reference_hash', 64);
            $table->string('message_type', 80);
            $table->string('target_link_uri_hash', 64);
            $table->string('jwt_evidence_checksum', 64);
            $table->string('status', 24)->default('accepted')->index();
            $table->timestampTz('launched_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'launch_key']);
            $table->unique(['tenant_id', 'nonce_hash']);
            $table->unique(['tenant_id', 'state_hash']);
        });

        Schema::create('learning_discussion_moderation_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learning_discussion_post_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 180);
            $table->string('decision', 24);
            $table->string('reason_code', 64);
            $table->string('evidence_checksum', 64);
            $table->foreignUuid('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('moderated_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('learning_certificate_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('template_key', 120);
            $table->string('title', 180);
            $table->unsignedInteger('version')->default(1);
            $table->string('layout_checksum', 64);
            $table->jsonb('completion_policy')->default('{}');
            $table->string('status', 24)->default('draft')->index();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'template_key', 'version'], 'learning_certificate_template_version');
        });

        Schema::create('learning_certificate_issuances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learning_certificate_template_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learning_artifact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('issuance_key', 180);
            $table->string('verification_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->string('status', 24)->default('queued')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revocation_reason_code', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'issuance_key']);
            $table->unique(['tenant_id', 'verification_hash']);
        });

        Schema::create('communication_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('communication_delivery_id')->constrained()->cascadeOnDelete();
            $table->string('attempt_key', 180);
            $table->unsignedInteger('attempt_number');
            $table->string('provider', 48);
            $table->string('request_checksum', 64);
            $table->string('provider_message_id_hash', 64)->nullable();
            $table->string('status', 24)->default('queued')->index();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('attempted_at')->nullable();
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'attempt_key']);
            $table->unique(['tenant_id', 'communication_delivery_id', 'attempt_number'], 'communication_delivery_attempt_identity');
        });

        Schema::create('learning_realtime_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 180);
            $table->string('channel_hash', 64);
            $table->string('event_type', 80);
            $table->string('payload_checksum', 64);
            $table->string('audience_policy', 80);
            $table->string('status', 24)->default('queued')->index();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestampTz('expires_at');
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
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
            'learning_artifacts',
            'lms_interoperability_packages',
            'lms_xapi_statements',
            'lms_lti_tool_registrations',
            'lms_lti_launches',
            'learning_discussion_moderation_events',
            'learning_certificate_templates',
            'learning_certificate_issuances',
            'communication_delivery_attempts',
            'learning_realtime_events',
        ];
    }
};
