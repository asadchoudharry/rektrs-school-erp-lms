<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('application_key', 180);
            $table->string('candidate_reference_hash', 64);
            $table->string('vacancy_code', 80);
            $table->string('stage', 32)->default('screening')->index();
            $table->string('document_bundle_checksum', 64);
            $table->string('status', 24)->default('active')->index();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'application_key']);
        });

        Schema::create('employee_leave_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->string('leave_key', 180);
            $table->string('leave_type', 48);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('requested_minutes');
            $table->unsignedInteger('balance_snapshot_minutes');
            $table->string('evidence_checksum', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'leave_key']);
        });

        Schema::create('employee_benefit_enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->string('enrollment_key', 180);
            $table->string('benefit_code', 80);
            $table->string('provider_reference_hash', 64);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('employer_minor')->default(0);
            $table->unsignedBigInteger('employee_minor')->default(0);
            $table->string('currency', 3);
            $table->string('evidence_checksum', 64);
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'enrollment_key']);
        });

        Schema::create('payroll_bank_export_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('payroll_run_id')->constrained()->restrictOnDelete();
            $table->string('export_key', 180);
            $table->string('bank_profile_reference', 120);
            $table->string('format', 24);
            $table->string('purpose', 180);
            $table->string('input_checksum', 64);
            $table->string('status', 24)->default('queued')->index();
            $table->string('artifact_disk', 48)->nullable();
            $table->string('artifact_path', 500)->nullable();
            $table->string('artifact_checksum', 64)->nullable();
            $table->unsignedBigInteger('artifact_size_bytes')->nullable();
            $table->timestampTz('expires_at');
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'export_key']);
        });

        Schema::create('library_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('library_item_id')->constrained()->restrictOnDelete();
            $table->string('borrower_type', 24);
            $table->uuid('borrower_id');
            $table->string('reservation_key', 180);
            $table->unsignedInteger('queue_position');
            $table->string('status', 24)->default('queued')->index();
            $table->timestampTz('reserved_at');
            $table->timestampTz('ready_until')->nullable();
            $table->timestampTz('fulfilled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reservation_key']);
        });

        Schema::create('library_fine_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('library_loan_id')->constrained()->cascadeOnDelete();
            $table->string('entry_key', 180);
            $table->string('entry_type', 24);
            $table->bigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('reason_code', 80);
            $table->string('evidence_checksum', 64);
            $table->foreignUuid('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('posted_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'entry_key']);
        });

        Schema::create('transport_vehicles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vehicle_code', 80);
            $table->string('registration_reference_hash', 64);
            $table->unsignedInteger('seat_capacity');
            $table->string('device_reference_hash', 64)->nullable();
            $table->date('inspection_due_on')->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'vehicle_code']);
        });

        Schema::create('transport_location_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('transport_vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('transport_route_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_key', 180);
            $table->string('provider', 48);
            $table->string('device_reference_hash', 64);
            $table->string('position_geohash', 16);
            $table->unsignedInteger('precision_meters');
            $table->unsignedInteger('speed_kph')->nullable();
            $table->string('payload_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('retention_expires_at');
            $table->string('status', 24)->default('accepted')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('transport_maintenance_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('transport_vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('order_key', 180);
            $table->string('maintenance_type', 80);
            $table->date('due_on');
            $table->unsignedBigInteger('estimated_cost_minor')->default(0);
            $table->string('currency', 3);
            $table->string('evidence_checksum', 64);
            $table->string('status', 24)->default('scheduled')->index();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'order_key']);
        });

        Schema::create('hostel_leave_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hostel_allocation_id')->constrained()->cascadeOnDelete();
            $table->string('leave_key', 180);
            $table->timestampTz('departs_at');
            $table->timestampTz('returns_at');
            $table->string('guardian_evidence_hash', 64);
            $table->string('destination_reference_hash', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'leave_key']);
        });

        Schema::create('hostel_welfare_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hostel_allocation_id')->constrained()->cascadeOnDelete();
            $table->string('case_key', 180);
            $table->string('category', 64);
            $table->string('severity', 24);
            $table->string('summary_checksum', 64);
            $table->string('safeguarding_basis', 80);
            $table->string('status', 24)->default('open')->index();
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('retention_expires_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'case_key']);
        });

        Schema::create('hostel_meal_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hostel_allocation_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 180);
            $table->string('meal_code', 48);
            $table->string('diet_policy_code', 80);
            $table->string('source', 32);
            $table->string('device_reference_hash', 64)->nullable();
            $table->string('payload_checksum', 64);
            $table->timestampTz('served_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('procurement_requisitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('requisition_key', 180);
            $table->string('department_code', 80);
            $table->jsonb('lines');
            $table->unsignedBigInteger('total_minor');
            $table->string('currency', 3);
            $table->string('purpose', 180);
            $table->string('control_checksum', 64);
            $table->string('status', 24)->default('review_ready')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'requisition_key']);
        });

        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('asset_code', 100);
            $table->string('serial_reference_hash', 64)->nullable();
            $table->string('asset_class', 80);
            $table->unsignedBigInteger('acquisition_cost_minor');
            $table->string('currency', 3);
            $table->date('acquired_on');
            $table->string('status', 24)->default('available')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'asset_code']);
        });

        Schema::create('asset_custody_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fixed_asset_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 180);
            $table->string('event_type', 24);
            $table->string('custodian_type', 32)->nullable();
            $table->uuid('custodian_id')->nullable();
            $table->string('location_code', 80);
            $table->string('condition_checksum', 64);
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('service_desk_tickets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ticket_key', 180);
            $table->string('requester_reference_hash', 64);
            $table->string('category', 64);
            $table->string('priority', 24);
            $table->string('summary_checksum', 64);
            $table->string('status', 24)->default('open')->index();
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('retention_expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'ticket_key']);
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
            'recruitment_applications',
            'employee_leave_requests',
            'employee_benefit_enrollments',
            'payroll_bank_export_jobs',
            'library_reservations',
            'library_fine_entries',
            'transport_vehicles',
            'transport_location_events',
            'transport_maintenance_orders',
            'hostel_leave_requests',
            'hostel_welfare_cases',
            'hostel_meal_events',
            'procurement_requisitions',
            'fixed_assets',
            'asset_custody_events',
            'service_desk_tickets',
        ];
    }
};
