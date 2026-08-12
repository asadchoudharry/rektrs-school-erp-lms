<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_portal_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->string('role_type', 20);
            $table->foreignUuid('student_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('guardian_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active')->index();
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->foreignUuid('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('linked_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->unique(['tenant_id', 'institution_id', 'user_id'], 'sis_portal_identity_user_unique');
            $table->index(['tenant_id', 'institution_id', 'role_type', 'status'], 'sis_portal_identity_scope_index');
        });

        DB::statement("ALTER TABLE sis_portal_identities ADD CONSTRAINT sis_portal_identity_principal_check CHECK ((role_type = 'student' AND student_id IS NOT NULL AND guardian_id IS NULL) OR (role_type = 'guardian' AND guardian_id IS NOT NULL AND student_id IS NULL))");
        DB::statement("CREATE UNIQUE INDEX sis_portal_identity_student_unique ON sis_portal_identities (tenant_id, institution_id, student_id) WHERE role_type = 'student' AND status = 'active'");
        DB::statement("CREATE UNIQUE INDEX sis_portal_identity_guardian_unique ON sis_portal_identities (tenant_id, institution_id, guardian_id) WHERE role_type = 'guardian' AND status = 'active'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sis_portal_identities ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE sis_portal_identities FORCE ROW LEVEL SECURITY');
            DB::statement(
                "CREATE POLICY tenant_isolation ON sis_portal_identities ".
                "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
                "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_portal_identities');
    }
};
