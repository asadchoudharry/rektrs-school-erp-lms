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
        Schema::create('sis_student_lifecycle_operation_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->string('transition', 24);
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->foreignUuid('from_enrollment_id')->nullable()->constrained('enrollments')->restrictOnDelete();
            $table->foreignUuid('to_enrollment_id')->nullable()->constrained('enrollments')->restrictOnDelete();
            $table->foreignUuid('lifecycle_event_id')->constrained('student_lifecycle_events')->restrictOnDelete();
            $table->foreignUuid('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('performed_at');
            $table->timestampsTz();

            $table->unique(
                ['tenant_id', 'request_key_hash'],
                'sis_lifecycle_request_key_unique',
            );
            $table->unique(
                ['tenant_id', 'lifecycle_event_id'],
                'sis_lifecycle_event_receipt_unique',
            );
            $table->index(
                ['tenant_id', 'student_id', 'performed_at'],
                'sis_lifecycle_student_history_index',
            );
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Student lifecycle hardening requires PostgreSQL.');
        }

        DB::statement('ALTER TABLE sis_student_lifecycle_operation_receipts ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE sis_student_lifecycle_operation_receipts FORCE ROW LEVEL SECURITY');
        DB::statement(
            'CREATE POLICY tenant_isolation ON sis_student_lifecycle_operation_receipts '.
            'AS PERMISSIVE FOR ALL '.
            "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
            "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_student_lifecycle_operation_receipts');
    }
};
