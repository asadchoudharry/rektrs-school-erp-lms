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
        Schema::table('students', function (Blueprint $table): void {
            $table->unsignedInteger('profile_version')->default(1);
        });
        Schema::table('guardians', function (Blueprint $table): void {
            $table->unsignedInteger('profile_version')->default(1);
        });
        Schema::table('households', function (Blueprint $table): void {
            $table->unsignedInteger('profile_version')->default(1);
        });

        Schema::create('sis_profile_correction_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('guardian_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('household_id')->nullable()->constrained()->restrictOnDelete();
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->unsignedInteger('expected_student_version');
            $table->unsignedInteger('expected_guardian_version')->nullable();
            $table->unsignedInteger('expected_household_version')->nullable();
            $table->jsonb('change_keys');
            $table->text('changes_ciphertext');
            $table->string('reason', 500);
            $table->char('evidence_checksum', 64);
            $table->char('before_checksum', 64);
            $table->char('proposed_checksum', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->char('after_checksum', 64)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'request_key_hash'], 'sis_profile_correction_request_key_unique');
            $table->index(['tenant_id', 'student_id', 'status'], 'sis_profile_correction_student_status_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('SIS profile correction workflow requires PostgreSQL.');
        }

        DB::statement(
            "CREATE UNIQUE INDEX sis_profile_correction_one_pending_student " .
            "ON sis_profile_correction_requests (tenant_id, student_id) WHERE status = 'pending'",
        );
        DB::statement('ALTER TABLE sis_profile_correction_requests ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE sis_profile_correction_requests FORCE ROW LEVEL SECURITY');
        DB::statement(
            'CREATE POLICY tenant_isolation ON sis_profile_correction_requests ' .
            'AS PERMISSIVE FOR ALL ' .
            "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) " .
            "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_profile_correction_requests');

        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn('profile_version');
        });
        Schema::table('guardians', function (Blueprint $table): void {
            $table->dropColumn('profile_version');
        });
        Schema::table('households', function (Blueprint $table): void {
            $table->dropColumn('profile_version');
        });
    }
};
