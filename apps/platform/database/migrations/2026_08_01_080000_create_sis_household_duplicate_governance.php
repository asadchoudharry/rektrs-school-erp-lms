<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_household_transfer_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('source_household_id')->constrained('households')->restrictOnDelete();
            $table->foreignUuid('target_household_id')->constrained('households')->restrictOnDelete();
            $table->foreignUuid('target_primary_guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->unsignedInteger('expected_student_version');
            $table->unsignedInteger('expected_source_household_version');
            $table->unsignedInteger('expected_target_household_version');
            $table->string('target_relationship', 60);
            $table->boolean('target_financial_responsibility')->default(false);
            $table->boolean('target_can_pick_up')->default(false);
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->text('reason_ciphertext');
            $table->char('evidence_checksum', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason_ciphertext')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'request_key_hash'], 'sis_household_transfer_request_key_unique');
            $table->index(['tenant_id', 'institution_id', 'status'], 'sis_household_transfer_queue_index');
        });

        Schema::create('sis_duplicate_student_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('canonical_student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('duplicate_student_id')->constrained('students')->restrictOnDelete();
            $table->unsignedInteger('expected_canonical_version');
            $table->unsignedInteger('expected_duplicate_version');
            $table->jsonb('matching_signals');
            $table->unsignedSmallInteger('confidence_basis_points');
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->text('reason_ciphertext');
            $table->char('evidence_checksum', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason_ciphertext')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'request_key_hash'], 'sis_duplicate_case_request_key_unique');
            $table->index(['tenant_id', 'institution_id', 'status'], 'sis_duplicate_case_queue_index');
        });

        Schema::create('student_identity_aliases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('canonical_student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('alias_student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUuid('duplicate_case_id')->constrained('sis_duplicate_student_cases')->restrictOnDelete();
            $table->timestampTz('resolved_at');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'alias_student_id'], 'student_identity_alias_unique');
            $table->index(['tenant_id', 'canonical_student_id'], 'student_identity_canonical_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('SIS household and duplicate governance requires PostgreSQL.');
        }

        DB::statement("CREATE UNIQUE INDEX sis_household_transfer_one_pending_student ON sis_household_transfer_requests (tenant_id, student_id) WHERE status = 'pending'");
        DB::statement("CREATE UNIQUE INDEX sis_duplicate_case_one_pending_alias ON sis_duplicate_student_cases (tenant_id, duplicate_student_id) WHERE status = 'pending'");

        foreach (['sis_household_transfer_requests', 'sis_duplicate_student_cases', 'student_identity_aliases'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY tenant_isolation ON {$table} AS PERMISSIVE FOR ALL " .
                "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) " .
                "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_identity_aliases');
        Schema::dropIfExists('sis_duplicate_student_cases');
        Schema::dropIfExists('sis_household_transfer_requests');
    }
};
