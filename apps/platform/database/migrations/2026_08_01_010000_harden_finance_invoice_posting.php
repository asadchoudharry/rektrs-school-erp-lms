<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_number_allocations', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'id'],
                'tenant_number_allocations_tenant_id_id_unique',
            );
        });

        Schema::table('finance_documents', function (Blueprint $table): void {
            $table->uuid('number_allocation_id')->nullable()->after('family_account_id');
            $table->char('request_key_hash', 64)->nullable()->after('number_allocation_id');
            $table->char('request_fingerprint', 64)->nullable()->after('request_key_hash');
            $table->foreign(
                ['tenant_id', 'number_allocation_id'],
                'finance_documents_number_allocation_tenant_foreign',
            )
                ->references(['tenant_id', 'id'])
                ->on('tenant_number_allocations')
                ->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'family_account_id', 'request_key_hash'],
                'finance_documents_request_replay_unique',
            );
            $table->unique(
                ['tenant_id', 'number_allocation_id'],
                'finance_documents_number_allocation_unique',
            );
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE finance_documents ADD CONSTRAINT finance_documents_request_evidence_complete ' .
                'CHECK ((request_key_hash IS NULL AND request_fingerprint IS NULL AND number_allocation_id IS NULL) OR ' .
                '(request_key_hash IS NOT NULL AND request_fingerprint IS NOT NULL AND number_allocation_id IS NOT NULL))',
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE finance_documents DROP CONSTRAINT IF EXISTS finance_documents_request_evidence_complete',
            );
        }

        Schema::table('finance_documents', function (Blueprint $table): void {
            $table->dropForeign('finance_documents_number_allocation_tenant_foreign');
            $table->dropUnique('finance_documents_request_replay_unique');
            $table->dropUnique('finance_documents_number_allocation_unique');
            $table->dropColumn(['number_allocation_id', 'request_key_hash', 'request_fingerprint']);
        });
        Schema::table('tenant_number_allocations', function (Blueprint $table): void {
            $table->dropUnique('tenant_number_allocations_tenant_id_id_unique');
        });
    }
};
