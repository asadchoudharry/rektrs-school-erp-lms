<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreignUuid('pending_plan_id')->nullable()->after('plan_id')->constrained('plans')->restrictOnDelete();
            $table->timestampTz('billing_anchor_at')->nullable()->after('trial_ends_at');
            $table->timestampTz('change_effective_at')->nullable()->after('billing_anchor_at');
            $table->timestampTz('grace_ends_at')->nullable()->after('change_effective_at');
            $table->timestampTz('canceled_at')->nullable()->after('grace_ends_at');
            $table->index(['tenant_id', 'change_effective_at']);
        });

        Schema::create('plan_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained()->cascadeOnDelete();
            $table->string('version_key', 180)->unique();
            $table->unsignedInteger('version');
            $table->string('status', 24)->index();
            $table->char('currency', 3);
            $table->string('billing_cycle', 16);
            $table->unsignedBigInteger('price_minor');
            $table->string('tax_behavior', 24);
            $table->jsonb('entitlements')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('content_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['plan_id', 'version']);
            $table->index(['plan_id', 'status', 'billing_cycle']);
        });

        Schema::create('subscription_change_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('from_plan_id')->constrained('plans')->restrictOnDelete();
            $table->foreignUuid('to_plan_id')->constrained('plans')->restrictOnDelete();
            $table->foreignUuid('to_plan_version_id')->constrained('plan_versions')->restrictOnDelete();
            $table->string('request_key', 180);
            $table->string('status', 24)->index();
            $table->string('effective_timing', 24);
            $table->unsignedInteger('expected_subscription_version');
            $table->bigInteger('proration_delta_minor');
            $table->char('currency', 3);
            $table->char('requested_by_hash', 64);
            $table->char('approved_by_hash', 64)->nullable();
            $table->char('request_checksum', 64);
            $table->char('approval_evidence_checksum', 64)->nullable();
            $table->timestampTz('effective_at');
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('applied_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'subscription_id', 'status']);
        });

        Schema::create('platform_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->constrained()->restrictOnDelete();
            $table->string('invoice_key', 180);
            $table->string('invoice_number', 48)->unique();
            $table->string('document_type', 24)->default('invoice');
            $table->string('status', 24)->index();
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('tax_minor');
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('balance_minor');
            $table->string('tax_profile_key', 80);
            $table->char('source_checksum', 64);
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('issued_at');
            $table->timestampTz('due_at');
            $table->timestampTz('settled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'invoice_key']);
            $table->index(['tenant_id', 'status', 'due_at']);
        });

        Schema::create('platform_invoice_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('platform_invoice_id')->constrained('platform_invoices')->cascadeOnDelete();
            $table->string('line_key', 120);
            $table->string('line_type', 32);
            $table->string('description', 240);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_amount_minor');
            $table->unsignedBigInteger('net_amount_minor');
            $table->unsignedBigInteger('tax_amount_minor');
            $table->unsignedBigInteger('total_amount_minor');
            $table->char('source_reference_hash', 64);
            $table->timestampTz('service_period_starts_at');
            $table->timestampTz('service_period_ends_at');
            $table->timestampsTz();
            $table->unique(['platform_invoice_id', 'line_key']);
            $table->index(['tenant_id', 'platform_invoice_id']);
        });

        Schema::create('platform_ledger_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('platform_invoice_id')->nullable()->constrained('platform_invoices')->restrictOnDelete();
            $table->uuid('reversal_of_id')->nullable();
            $table->string('entry_key', 180);
            $table->string('account_code', 64);
            $table->string('direction', 8);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->char('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'entry_key']);
            $table->unique(['tenant_id', 'id'], 'platform_ledger_tenant_entry_unique');
            $table->index(['tenant_id', 'platform_invoice_id', 'occurred_at']);
            $table->index(['tenant_id', 'reversal_of_id'], 'platform_ledger_reversal_lookup');
        });

        Schema::table('platform_ledger_entries', function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'reversal_of_id'], 'platform_ledger_reversal_tenant_fk')
                ->references(['tenant_id', 'id'])
                ->on('platform_ledger_entries')
                ->restrictOnDelete();
        });

        Schema::create('platform_gateway_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('platform_invoice_id')->constrained('platform_invoices')->restrictOnDelete();
            $table->string('provider', 32);
            $table->char('provider_event_id_hash', 64);
            $table->string('event_type', 64);
            $table->char('signature_evidence_checksum', 64);
            $table->char('payload_checksum', 64);
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 24)->index();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['provider', 'provider_event_id_hash']);
            $table->index(['tenant_id', 'platform_invoice_id', 'status']);
        });

        Schema::create('platform_usage_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('meter_key', 120);
            $table->unsignedBigInteger('quantity');
            $table->char('source_checksum', 64);
            $table->timestampTz('window_starts_at');
            $table->timestampTz('window_ends_at');
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->unique(['subscription_id', 'meter_key', 'window_starts_at', 'window_ends_at']);
            $table->index(['tenant_id', 'meter_key', 'window_ends_at']);
        });

        Schema::create('platform_dunning_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('platform_invoice_id')->constrained('platform_invoices')->restrictOnDelete();
            $table->string('case_key', 180);
            $table->string('status', 24)->index();
            $table->string('policy_key', 80);
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->string('next_action', 64);
            $table->char('override_requested_by_hash', 64)->nullable();
            $table->char('override_approved_by_hash', 64)->nullable();
            $table->char('evidence_checksum', 64);
            $table->timestampTz('grace_ends_at');
            $table->timestampTz('next_action_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'case_key']);
            $table->index(['tenant_id', 'status', 'next_action_at']);
        });

        Schema::create('platform_billing_reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('run_key', 180);
            $table->string('source_system', 80);
            $table->string('status', 24)->index();
            $table->char('source_checksum', 64);
            $table->unsignedBigInteger('source_row_count');
            $table->unsignedBigInteger('target_row_count');
            $table->unsignedBigInteger('invoice_total_minor');
            $table->unsignedBigInteger('ledger_debit_minor');
            $table->unsignedBigInteger('ledger_credit_minor');
            $table->unsignedInteger('gateway_event_count');
            $table->unsignedInteger('unmatched_gateway_event_count');
            $table->unsignedInteger('blocking_item_count');
            $table->char('report_checksum', 64);
            $table->timestampTz('reconciled_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key']);
            $table->index(['tenant_id', 'status', 'reconciled_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'subscription_change_requests',
                'platform_invoices',
                'platform_invoice_lines',
                'platform_ledger_entries',
                'platform_gateway_events',
                'platform_usage_snapshots',
                'platform_dunning_cases',
                'platform_billing_reconciliation_runs',
            ] as $table) {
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
        Schema::dropIfExists('platform_billing_reconciliation_runs');
        Schema::dropIfExists('platform_dunning_cases');
        Schema::dropIfExists('platform_usage_snapshots');
        Schema::dropIfExists('platform_gateway_events');
        Schema::dropIfExists('platform_ledger_entries');
        Schema::dropIfExists('platform_invoice_lines');
        Schema::dropIfExists('platform_invoices');
        Schema::dropIfExists('subscription_change_requests');
        Schema::dropIfExists('plan_versions');

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropForeign(['pending_plan_id']);
            $table->dropIndex(['tenant_id', 'change_effective_at']);
            $table->dropColumn([
                'pending_plan_id',
                'billing_anchor_at',
                'change_effective_at',
                'grace_ends_at',
                'canceled_at',
            ]);
        });
    }
};
