<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 48);
            $table->string('mode', 16)->default('sandbox');
            $table->string('status', 24)->default('disabled')->index();
            $table->string('merchant_reference_hash', 64);
            $table->string('secret_reference', 180);
            $table->jsonb('allowed_currencies')->default('[]');
            $table->jsonb('capabilities')->default('[]');
            $table->unsignedInteger('configuration_version')->default(1);
            $table->foreignUuid('system_actor_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'provider', 'mode']);
        });

        Schema::create('fee_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fee_plan_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('assignment_key', 160);
            $table->string('billing_cycle', 32);
            $table->date('assigned_on');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('next_due_on')->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->jsonb('evidence')->default('{}');
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'assignment_key']);
        });

        Schema::create('finance_receipt_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('finance_payment_id')->constrained()->cascadeOnDelete();
            $table->string('format', 16);
            $table->string('locale', 16)->default('en');
            $table->string('purpose', 250);
            $table->string('status', 24)->default('queued')->index();
            $table->string('artifact_disk', 48)->nullable();
            $table->string('artifact_path', 500)->nullable();
            $table->string('artifact_checksum', 64)->nullable();
            $table->string('artifact_mime', 120)->nullable();
            $table->unsignedBigInteger('artifact_size_bytes')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'finance_payment_id', 'format', 'locale']);
        });

        Schema::create('fee_reminder_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('channel', 24);
            $table->string('template_key', 120);
            $table->string('consent_basis', 80);
            $table->jsonb('audience_filters')->default('{}');
            $table->string('timezone', 80);
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('scheduled_for')->nullable();
            $table->timestampsTz();
        });

        Schema::create('fee_reminder_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fee_reminder_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('destination_hash', 64);
            $table->string('status', 24)->default('queued')->index();
            $table->string('provider_message_id', 160)->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('scheduled_for');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'fee_reminder_campaign_id',
                'family_account_id',
                'finance_document_id',
            ], 'fee_reminder_delivery_identity');
        });

        Schema::create('finance_accounting_periods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period_code', 48);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('currency', 3);
            $table->string('status', 24)->default('open')->index();
            $table->unsignedBigInteger('debit_control_minor')->default(0);
            $table->unsignedBigInteger('credit_control_minor')->default(0);
            $table->unsignedBigInteger('open_receivable_minor')->default(0);
            $table->jsonb('control_evidence')->default('{}');
            $table->foreignUuid('close_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('close_requested_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'period_code']);
        });

        Schema::create('finance_export_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('export_type', 64);
            $table->string('format', 16);
            $table->string('purpose', 250);
            $table->jsonb('filters')->default('{}');
            $table->string('status', 24)->default('queued')->index();
            $table->string('artifact_disk', 48)->nullable();
            $table->string('artifact_path', 500)->nullable();
            $table->string('artifact_checksum', 64)->nullable();
            $table->string('artifact_mime', 120)->nullable();
            $table->unsignedBigInteger('artifact_size_bytes')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tenantTables() as $table) {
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
        foreach (array_reverse($this->tenantTables()) as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'payment_gateway_profiles',
            'fee_assignments',
            'finance_receipt_jobs',
            'fee_reminder_campaigns',
            'fee_reminder_deliveries',
            'finance_accounting_periods',
            'finance_export_jobs',
        ];
    }
};
