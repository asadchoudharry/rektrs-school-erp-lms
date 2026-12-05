<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_plans', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'fee_plans_tenant_id_unique');
        });

        Schema::table('finance_documents', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'finance_documents_tenant_id_unique');
        });

        Schema::create('hostel_fee_schedules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->string('hostel_code', 80);
            $table->uuid('fee_plan_id');
            $table->foreign(['tenant_id', 'fee_plan_id'])
                ->references(['tenant_id', 'id'])
                ->on('fee_plans')
                ->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(
                ['tenant_id', 'institution_id', 'campus_id', 'hostel_code'],
            );
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('hostel_fee_charges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('hostel_allocation_id');
            $table->foreign(['tenant_id', 'hostel_allocation_id'])
                ->references(['tenant_id', 'id'])
                ->on('hostel_allocations')
                ->restrictOnDelete();
            $table->uuid('hostel_fee_schedule_id');
            $table->foreign(['tenant_id', 'hostel_fee_schedule_id'])
                ->references(['tenant_id', 'id'])
                ->on('hostel_fee_schedules')
                ->restrictOnDelete();
            $table->uuid('finance_document_id');
            $table->foreign(['tenant_id', 'finance_document_id'])
                ->references(['tenant_id', 'id'])
                ->on('finance_documents')
                ->restrictOnDelete();
            $table->string('period_key', 24);
            $table->string('request_fingerprint', 64);
            $table->foreignUuid('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'id'], 'hostel_fee_charges_tenant_id_unique');
            $table->unique(['tenant_id', 'hostel_allocation_id', 'period_key']);
            $table->unique(['tenant_id', 'finance_document_id']);
        });

        Schema::create('hostel_fee_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('hostel_fee_charge_id');
            $table->foreign(['tenant_id', 'hostel_fee_charge_id'])
                ->references(['tenant_id', 'id'])
                ->on('hostel_fee_charges')
                ->restrictOnDelete();
            $table->foreignUuid('finance_payment_id')->constrained()->restrictOnDelete();
            $table->string('request_key_hash', 64);
            $table->string('request_fingerprint', 64);
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->unique(['tenant_id', 'finance_payment_id']);
        });

        foreach (['hostel_fee_schedules', 'hostel_fee_charges', 'hostel_fee_payments'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY tenant_isolation ON {$table} "
                ."USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) "
                ."WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hostel_fee_payments');
        Schema::dropIfExists('hostel_fee_charges');
        Schema::dropIfExists('hostel_fee_schedules');

        Schema::table('finance_documents', function (Blueprint $table): void {
            $table->dropUnique('finance_documents_tenant_id_unique');
        });

        Schema::table('fee_plans', function (Blueprint $table): void {
            $table->dropUnique('fee_plans_tenant_id_unique');
        });
    }
};
