<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->dropUnique('admission_applications_tenant_id_application_number_unique');
            $table->uuid('number_allocation_id')->nullable()->after('campus_id');
            $table->char('request_key_hash', 64)->nullable()->after('number_allocation_id');
            $table->char('request_fingerprint', 64)->nullable()->after('request_key_hash');
            $table->char('duplicate_identity_hash', 64)->nullable()->after('request_fingerprint');
            $table->foreign(
                ['tenant_id', 'number_allocation_id'],
                'admission_applications_number_allocation_tenant_foreign',
            )
                ->references(['tenant_id', 'id'])
                ->on('tenant_number_allocations')
                ->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'institution_id', 'application_number'],
                'admission_applications_institution_number_unique',
            );
            $table->unique(
                ['tenant_id', 'institution_id', 'request_key_hash'],
                'admission_applications_request_replay_unique',
            );
            $table->unique(
                ['tenant_id', 'number_allocation_id'],
                'admission_applications_number_allocation_unique',
            );
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE admission_applications ADD CONSTRAINT admission_applications_request_evidence_complete ' .
                'CHECK ((request_key_hash IS NULL AND request_fingerprint IS NULL AND number_allocation_id IS NULL) OR ' .
                '(request_key_hash IS NOT NULL AND request_fingerprint IS NOT NULL AND number_allocation_id IS NOT NULL))',
            );
            DB::statement(
                "CREATE UNIQUE INDEX admission_applications_active_duplicate_identity_unique " .
                "ON admission_applications (tenant_id, institution_id, duplicate_identity_hash) " .
                "WHERE duplicate_identity_hash IS NOT NULL AND status NOT IN ('rejected', 'withdrawn')",
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'DROP INDEX IF EXISTS admission_applications_active_duplicate_identity_unique',
            );
            DB::statement(
                'ALTER TABLE admission_applications DROP CONSTRAINT IF EXISTS admission_applications_request_evidence_complete',
            );
        }

        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->dropForeign('admission_applications_number_allocation_tenant_foreign');
            $table->dropUnique('admission_applications_institution_number_unique');
            $table->dropUnique('admission_applications_request_replay_unique');
            $table->dropUnique('admission_applications_number_allocation_unique');
            $table->dropColumn([
                'number_allocation_id',
                'request_key_hash',
                'request_fingerprint',
                'duplicate_identity_hash',
            ]);
            $table->unique(['tenant_id', 'application_number']);
        });
    }
};
