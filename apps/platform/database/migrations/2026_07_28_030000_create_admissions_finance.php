<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('code', 48);
            $table->date('opens_on');
            $table->date('closes_on');
            $table->string('status', 24)->default('draft')->index();
            $table->jsonb('eligibility_rules')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('admission_applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('admission_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_program_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_class_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('converted_student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('application_number', 64);
            $table->string('applicant_name', 160);
            $table->string('guardian_name', 160);
            $table->text('guardian_email_encrypted')->nullable();
            $table->text('guardian_phone_encrypted')->nullable();
            $table->string('source', 48)->default('online');
            $table->string('status', 32)->default('submitted')->index();
            $table->unsignedInteger('score_basis_points')->nullable();
            $table->jsonb('document_checklist')->nullable();
            $table->jsonb('duplicate_fingerprint')->nullable();
            $table->timestampTz('submitted_at');
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'application_number']);
        });

        Schema::create('admission_application_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('admission_application_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('reason', 250)->nullable();
            $table->jsonb('evidence')->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
        });

        Schema::create('fee_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_class_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('code', 48);
            $table->char('currency', 3);
            $table->string('billing_frequency', 24);
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code', 'version']);
        });

        Schema::create('fee_plan_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fee_plan_id')->constrained()->cascadeOnDelete();
            $table->string('fee_code', 48);
            $table->string('name', 160);
            $table->bigInteger('amount_minor');
            $table->date('due_on')->nullable();
            $table->boolean('refundable')->default(false);
            $table->boolean('optional')->default(false);
            $table->jsonb('tax_profile')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'fee_plan_id', 'fee_code']);
        });

        Schema::create('family_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('household_id')->nullable()->constrained()->nullOnDelete();
            $table->string('account_number', 64);
            $table->char('currency', 3);
            $table->string('status', 24)->default('active')->index();
            $table->bigInteger('credit_limit_minor')->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'account_number']);
        });

        Schema::create('finance_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('admission_application_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 64);
            $table->string('document_type', 24)->default('invoice')->index();
            $table->char('currency', 3);
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('discount_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->bigInteger('open_minor');
            $table->string('status', 24)->default('open')->index();
            $table->date('issued_on');
            $table->date('due_on');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'document_number']);
        });

        Schema::create('finance_document_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_document_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fee_plan_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('line_code', 48);
            $table->string('description', 250);
            $table->bigInteger('quantity_scaled')->default(100);
            $table->bigInteger('unit_amount_minor');
            $table->bigInteger('discount_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('line_total_minor');
            $table->timestampsTz();
        });

        Schema::create('finance_ledger_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('entry_number', 80);
            $table->string('entry_type', 32)->index();
            $table->bigInteger('debit_minor')->default(0);
            $table->bigInteger('credit_minor')->default(0);
            $table->char('currency', 3);
            $table->string('reference_type', 80);
            $table->uuid('reference_id');
            $table->string('description', 250);
            $table->timestampTz('posted_at');
            $table->foreignUuid('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'entry_number']);
            $table->unique(['tenant_id', 'reference_type', 'reference_id', 'entry_type']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE finance_ledger_entries ADD CONSTRAINT finance_ledger_debit_nonnegative CHECK (debit_minor >= 0)');
            DB::statement('ALTER TABLE finance_ledger_entries ADD CONSTRAINT finance_ledger_credit_nonnegative CHECK (credit_minor >= 0)');
            DB::statement('ALTER TABLE finance_ledger_entries ADD CONSTRAINT finance_ledger_exactly_one_side CHECK ((debit_minor = 0) <> (credit_minor = 0))');
        }

        Schema::create('fee_concessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('finance_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('concession_type', 32);
            $table->bigInteger('amount_minor');
            $table->string('reason', 250);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('finance_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_number', 64);
            $table->string('provider', 48);
            $table->string('provider_reference', 160)->nullable();
            $table->string('channel', 32);
            $table->char('currency', 3);
            $table->bigInteger('amount_minor');
            $table->bigInteger('unallocated_minor')->default(0);
            $table->string('status', 24)->default('posted')->index();
            $table->timestampTz('received_at');
            $table->foreignUuid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'receipt_number']);
            $table->unique(['tenant_id', 'provider', 'provider_reference']);
        });

        Schema::create('finance_payment_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_document_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_minor');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'finance_payment_id', 'finance_document_id']);
        });

        Schema::create('finance_refunds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_payment_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_minor');
            $table->string('reason', 250);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('provider_refund_reference', 160)->nullable();
            $table->timestampsTz();
        });

        Schema::create('payment_gateway_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 48);
            $table->string('provider_event_id', 160);
            $table->string('event_type', 120);
            $table->string('signature_hash', 64);
            $table->string('payload_hash', 64);
            $table->jsonb('normalized_payload');
            $table->string('status', 24)->default('received')->index();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'provider', 'provider_event_id']);
        });

        Schema::create('finance_migration_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('source_name', 120);
            $table->string('source_fingerprint', 64);
            $table->jsonb('expected_totals');
            $table->jsonb('observed_totals');
            $table->jsonb('checks');
            $table->string('status', 24)->default('review_required')->index();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('rehearsed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'source_fingerprint']);
        });

        Schema::create('finance_migration_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('finance_migration_batch_id')->constrained()->cascadeOnDelete();
            $table->string('severity', 24)->index();
            $table->string('issue_type', 80)->index();
            $table->string('source_table', 120);
            $table->string('source_id', 120)->nullable();
            $table->jsonb('payload')->nullable();
            $table->string('status', 24)->default('open')->index();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('finance_outbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 120)->index();
            $table->string('aggregate_type', 80);
            $table->uuid('aggregate_id');
            $table->jsonb('payload');
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('available_at');
            $table->timestampTz('published_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_type', 'aggregate_id']);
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
            'admission_campaigns',
            'admission_applications',
            'admission_application_events',
            'fee_plans',
            'fee_plan_lines',
            'family_accounts',
            'finance_documents',
            'finance_document_lines',
            'finance_ledger_entries',
            'fee_concessions',
            'finance_payments',
            'finance_payment_allocations',
            'finance_refunds',
            'payment_gateway_events',
            'finance_migration_batches',
            'finance_migration_reviews',
            'finance_outbox',
        ];
    }
};
