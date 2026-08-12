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
            $table->char('student_identity_hash', 64)->nullable()->after('admission_identity_hash');
        });

        Schema::create('sis_student_enrollment_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('campus_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('household_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('guardian_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->restrictOnDelete();
            $table->uuid('student_number_allocation_id');
            $table->uuid('household_number_allocation_id')->nullable();
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->foreignUuid('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('enrolled_at');
            $table->timestampsTz();

            foreach ([
                'student_number_allocation_id' => 'sis_enrollment_student_number_tenant_foreign',
                'household_number_allocation_id' => 'sis_enrollment_household_number_tenant_foreign',
            ] as $column => $constraint) {
                $table->foreign(['tenant_id', $column], $constraint)
                    ->references(['tenant_id', 'id'])
                    ->on('tenant_number_allocations')
                    ->restrictOnDelete();
            }

            $table->unique(['tenant_id', 'request_key_hash'], 'sis_enrollment_request_key_unique');
            $table->unique(['tenant_id', 'student_id'], 'sis_enrollment_student_unique');
            $table->unique(['tenant_id', 'enrollment_id'], 'sis_enrollment_record_unique');
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Direct student enrollment hardening requires PostgreSQL.');
        }

        DB::statement(
            'CREATE UNIQUE INDEX students_identity_unique '.
            'ON students (tenant_id, institution_id, student_identity_hash) '.
            'WHERE student_identity_hash IS NOT NULL',
        );
        DB::statement('ALTER TABLE sis_student_enrollment_receipts ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE sis_student_enrollment_receipts FORCE ROW LEVEL SECURITY');
        DB::statement(
            'CREATE POLICY tenant_isolation ON sis_student_enrollment_receipts '.
            'AS PERMISSIVE FOR ALL '.
            "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
            "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_student_enrollment_receipts');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS students_identity_unique');
        }
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn('student_identity_hash');
        });
    }
};
