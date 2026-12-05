<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hostel_allocations', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'hostel_allocations_tenant_id_unique');
        });
        Schema::create('hostel_visitors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('hostel_allocation_id');
            $table->foreign(['tenant_id', 'hostel_allocation_id'])->references(['tenant_id', 'id'])->on('hostel_allocations')->restrictOnDelete();
            $table->string('visit_key', 180);
            $table->text('visitor_name');
            $table->text('contact_number')->nullable();
            $table->text('purpose');
            $table->string('status', 24)->default('expected');
            $table->timestampTz('expected_at');
            $table->timestampTz('checked_in_at')->nullable();
            $table->timestampTz('checked_out_at')->nullable();
            $table->timestampTz('retention_expires_at');
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'visit_key']);
            $table->index(['tenant_id', 'hostel_allocation_id', 'status']);
        });
        DB::statement("ALTER TABLE hostel_visitors ADD CONSTRAINT hostel_visitors_status_check CHECK (status IN ('expected', 'checked_in', 'checked_out', 'cancelled'))");
        DB::statement('ALTER TABLE hostel_visitors ADD CONSTRAINT hostel_visitors_retention_check CHECK (retention_expires_at > expected_at)');
        DB::statement('ALTER TABLE hostel_visitors ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE hostel_visitors FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON hostel_visitors USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('hostel_visitors');
        Schema::table('hostel_allocations', function (Blueprint $table): void {
            $table->dropUnique('hostel_allocations_tenant_id_unique');
        });
    }
};
