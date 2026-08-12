<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_number', 80);
            $table->string('display_name', 180);
            $table->string('department_code', 80);
            $table->string('designation_code', 80);
            $table->string('employment_type', 32);
            $table->string('status', 24)->default('onboarding')->index();
            $table->date('joined_on');
            $table->date('ended_on')->nullable();
            $table->string('contact_reference_hash', 64)->nullable();
            $table->string('document_bundle_checksum', 64)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'employee_number']);
        });

        Schema::create('employment_lifecycle_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 180);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('reason_code', 80);
            $table->string('evidence_checksum', 64);
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('payroll_periods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('period_key', 80);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('currency', 3);
            $table->string('status', 24)->default('open')->index();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'period_key']);
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('payroll_period_id')->constrained()->restrictOnDelete();
            $table->string('run_key', 180);
            $table->string('status', 24)->default('prepared')->index();
            $table->unsignedBigInteger('gross_minor')->default(0);
            $table->unsignedBigInteger('deduction_minor')->default(0);
            $table->unsignedBigInteger('net_minor')->default(0);
            $table->unsignedInteger('employee_count')->default(0);
            $table->string('input_checksum', 64);
            $table->string('control_checksum', 64);
            $table->foreignUuid('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'run_key']);
        });

        Schema::create('payroll_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('deduction_minor');
            $table->unsignedBigInteger('net_minor');
            $table->jsonb('earning_lines')->default('[]');
            $table->jsonb('deduction_lines')->default('[]');
            $table->string('calculation_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'payroll_run_id', 'employee_id']);
        });

        Schema::create('library_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('accession_number', 100);
            $table->string('barcode', 120);
            $table->string('title', 240);
            $table->string('isbn', 32)->nullable();
            $table->string('shelf_code', 80)->nullable();
            $table->string('status', 24)->default('available')->index();
            $table->unsignedInteger('replacement_cost_minor')->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'accession_number']);
            $table->unique(['tenant_id', 'barcode']);
        });

        Schema::create('library_loans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('library_item_id')->constrained()->restrictOnDelete();
            $table->string('borrower_type', 24);
            $table->uuid('borrower_id');
            $table->string('loan_key', 180);
            $table->timestampTz('issued_at');
            $table->timestampTz('due_at');
            $table->timestampTz('returned_at')->nullable();
            $table->string('status', 24)->default('issued')->index();
            $table->unsignedBigInteger('fine_minor')->default(0);
            $table->string('condition_out_checksum', 64);
            $table->string('condition_in_checksum', 64)->nullable();
            $table->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'loan_key']);
        });

        Schema::create('transport_routes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('route_code', 80);
            $table->string('name', 180);
            $table->string('timezone', 80);
            $table->unsignedInteger('capacity');
            $table->jsonb('stops')->default('[]');
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'route_code']);
        });

        Schema::create('transport_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('transport_route_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('assignment_key', 180);
            $table->string('pickup_stop_code', 80);
            $table->string('dropoff_stop_code', 80);
            $table->string('guardian_permission_hash', 64);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'assignment_key']);
        });

        Schema::create('transport_boarding_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('transport_assignment_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 180);
            $table->string('event_type', 24);
            $table->string('source', 32);
            $table->string('stop_code', 80);
            $table->string('device_reference_hash', 64);
            $table->string('payload_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->string('review_status', 24)->default('accepted')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('hostel_rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hostel_code', 80);
            $table->string('room_code', 80);
            $table->unsignedInteger('capacity');
            $table->string('resident_policy', 80);
            $table->string('status', 24)->default('available')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'hostel_code', 'room_code']);
        });

        Schema::create('hostel_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hostel_room_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('allocation_key', 180);
            $table->string('bed_code', 32);
            $table->string('guardian_evidence_hash', 64);
            $table->timestampTz('check_in_at');
            $table->timestampTz('check_out_at')->nullable();
            $table->string('status', 24)->default('approved')->index();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'allocation_key']);
        });

        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_code', 100);
            $table->string('name', 180);
            $table->string('unit_code', 32);
            $table->string('store_code', 80);
            $table->bigInteger('quantity_on_hand')->default(0);
            $table->bigInteger('reorder_level')->default(0);
            $table->unsignedBigInteger('unit_cost_minor')->default(0);
            $table->string('status', 24)->default('active')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'store_code', 'item_code']);
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained()->restrictOnDelete();
            $table->string('movement_key', 180);
            $table->string('movement_type', 24);
            $table->bigInteger('quantity');
            $table->bigInteger('balance_after');
            $table->string('purpose_code', 80);
            $table->string('custodian_type', 32)->nullable();
            $table->uuid('custodian_id')->nullable();
            $table->string('evidence_checksum', 64);
            $table->foreignUuid('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('posted_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'movement_key']);
        });

        Schema::create('front_office_visits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('visit_key', 180);
            $table->string('visitor_reference_hash', 64);
            $table->string('contact_reference_hash', 64)->nullable();
            $table->string('purpose_code', 80);
            $table->foreignUuid('host_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('gate_pass_number', 80);
            $table->jsonb('allowed_areas')->default('[]');
            $table->string('consent_basis', 80);
            $table->string('status', 24)->default('expected')->index();
            $table->timestampTz('expected_at');
            $table->timestampTz('checked_in_at')->nullable();
            $table->timestampTz('checked_out_at')->nullable();
            $table->timestampTz('retention_expires_at');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'visit_key']);
            $table->unique(['tenant_id', 'gate_pass_number']);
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
            'employees',
            'employment_lifecycle_events',
            'payroll_periods',
            'payroll_runs',
            'payroll_entries',
            'library_items',
            'library_loans',
            'transport_routes',
            'transport_assignments',
            'transport_boarding_events',
            'hostel_rooms',
            'hostel_allocations',
            'inventory_items',
            'inventory_movements',
            'front_office_visits',
        ];
    }
};
