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
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->date('date_of_birth')->nullable()->after('applicant_name');
        });
        Schema::table('students', function (Blueprint $table): void {
            $table->char('admission_identity_hash', 64)->nullable()->after('household_id');
        });

        Schema::create('admission_enrollment_conversions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('campus_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('admission_application_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('household_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('guardian_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->restrictOnDelete();
            $table->uuid('student_number_allocation_id');
            $table->uuid('household_number_allocation_id')->nullable();
            $table->uuid('family_account_number_allocation_id')->nullable();
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->foreignUuid('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('converted_at');
            $table->timestampsTz();

            foreach ([
                'student_number_allocation_id' => 'admission_conversion_student_number_tenant_foreign',
                'household_number_allocation_id' => 'admission_conversion_household_number_tenant_foreign',
                'family_account_number_allocation_id' => 'admission_conversion_account_number_tenant_foreign',
            ] as $column => $constraint) {
                $table->foreign(['tenant_id', $column], $constraint)
                    ->references(['tenant_id', 'id'])
                    ->on('tenant_number_allocations')
                    ->restrictOnDelete();
            }

            $table->unique(
                ['tenant_id', 'admission_application_id'],
                'admission_conversion_application_unique',
            );
            $table->unique(
                ['tenant_id', 'request_key_hash'],
                'admission_conversion_request_key_unique',
            );
            $table->unique(['tenant_id', 'student_id'], 'admission_conversion_student_unique');
            $table->unique(['tenant_id', 'enrollment_id'], 'admission_conversion_enrollment_unique');
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Admission conversion requires PostgreSQL.');
        }

        DB::statement(
            'CREATE UNIQUE INDEX students_admission_identity_unique '.
            'ON students (tenant_id, institution_id, admission_identity_hash) '.
            'WHERE admission_identity_hash IS NOT NULL',
        );

        DB::statement('ALTER TABLE admission_enrollment_conversions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE admission_enrollment_conversions FORCE ROW LEVEL SECURITY');
        DB::statement(
            'CREATE POLICY tenant_isolation ON admission_enrollment_conversions '.
            'AS PERMISSIVE FOR ALL '.
            "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
            "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_enrollment_conversions');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS students_admission_identity_unique');
        }
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn('admission_identity_hash');
        });

        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->dropColumn('date_of_birth');
        });
    }
};
