<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('invitation_key', 180);
            $table->char('recipient_email_hash', 64);
            $table->char('token_hash', 64)->unique();
            $table->string('role_key', 80);
            $table->jsonb('permissions')->default('[]');
            $table->string('status', 32)->index();
            $table->char('invited_by_hash', 64);
            $table->foreignUuid('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('mfa_required')->default(false);
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'invitation_key']);
            $table->index(['tenant_id', 'recipient_email_hash', 'status']);
        });

        Schema::create('tenant_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('role_key', 80);
            $table->string('name', 120);
            $table->jsonb('permissions')->default('[]');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_privileged')->default(false);
            $table->boolean('is_system')->default(false);
            $table->string('status', 24)->default('active')->index();
            $table->char('updated_by_hash', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'role_key']);
        });

        Schema::create('tenant_role_assignment_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('assignment_key', 180);
            $table->foreignUuid('tenant_membership_id')->constrained('tenant_memberships')->cascadeOnDelete();
            $table->foreignUuid('tenant_role_id')->constrained('tenant_roles')->restrictOnDelete();
            $table->string('previous_role_key', 80)->nullable();
            $table->string('assigned_role_key', 80);
            $table->char('assigned_by_hash', 64);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('assigned_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'assignment_key']);
        });

        Schema::create('mfa_enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('method', 24);
            $table->string('secret_reference', 180);
            $table->char('challenge_checksum', 64);
            $table->jsonb('recovery_code_hashes')->default('[]');
            $table->string('status', 24)->index();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('last_recovered_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id', 'method']);
        });

        Schema::create('mfa_recovery_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mfa_enrollment_id')->constrained('mfa_enrollments')->cascadeOnDelete();
            $table->string('recovery_key', 180);
            $table->char('recovery_code_hash', 64);
            $table->char('actor_hash', 64);
            $table->string('result', 24);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'recovery_key']);
        });

        Schema::create('tenant_domains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('domain_key', 180);
            $table->string('hostname', 253);
            $table->char('verification_token_hash', 64);
            $table->char('dns_evidence_checksum', 64)->nullable();
            $table->string('status', 32)->index();
            $table->string('certificate_status', 32)->default('not_requested');
            $table->char('requested_by_hash', 64);
            $table->timestampTz('verification_expires_at');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'domain_key']);
            $table->unique('hostname');
        });

        Schema::create('tenant_support_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('session_key', 180);
            $table->string('purpose_code', 80);
            $table->jsonb('scopes')->default('[]');
            $table->char('requested_by_hash', 64);
            $table->char('tenant_approved_by_hash', 64);
            $table->char('platform_approved_by_hash', 64)->nullable();
            $table->char('session_token_hash', 64)->nullable()->unique();
            $table->char('approval_evidence_checksum', 64);
            $table->string('status', 32)->index();
            $table->timestampTz('approval_expires_at');
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('expires_at')->nullable()->index();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'session_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'tenant_invitations',
                'tenant_roles',
                'tenant_role_assignment_events',
                'mfa_enrollments',
                'mfa_recovery_events',
                'tenant_domains',
                'tenant_support_sessions',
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
        Schema::dropIfExists('tenant_support_sessions');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('mfa_recovery_events');
        Schema::dropIfExists('mfa_enrollments');
        Schema::dropIfExists('tenant_role_assignment_events');
        Schema::dropIfExists('tenant_roles');
        Schema::dropIfExists('tenant_invitations');
    }
};
