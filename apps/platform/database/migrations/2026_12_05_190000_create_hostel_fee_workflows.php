<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('fee_plans', fn (Blueprint $t) => $t->unique(['tenant_id','id'],'fee_plans_tenant_id_unique'));
  Schema::table('hostel_allocations', fn (Blueprint $t) => $t->unique(['tenant_id','id'],'hostel_allocations_tenant_id_unique'));
  Schema::table('finance_documents', fn (Blueprint $t) => $t->unique(['tenant_id','id'],'finance_documents_tenant_id_unique'));
  Schema::create('hostel_fee_schedules', function(Blueprint $t): void {
   $t->uuid('id')->primary(); $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
   $t->foreignUuid('institution_id')->constrained()->cascadeOnDelete(); $t->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
   $t->string('hostel_code',80); $t->uuid('fee_plan_id');
   $t->foreign(['tenant_id','fee_plan_id'])->references(['tenant_id','id'])->on('fee_plans')->restrictOnDelete();
   $t->string('status',20)->default('active'); $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
   $t->timestampsTz(); $t->unique(['tenant_id','institution_id','campus_id','hostel_code']); $t->unique(['tenant_id','id']);
  });
  Schema::create('hostel_fee_charges', function(Blueprint $t): void {
   $t->uuid('id')->primary(); $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
   $t->uuid('hostel_allocation_id'); $t->foreign(['tenant_id','hostel_allocation_id'])->references(['tenant_id','id'])->on('hostel_allocations')->restrictOnDelete();
   $t->uuid('hostel_fee_schedule_id'); $t->foreign(['tenant_id','hostel_fee_schedule_id'])->references(['tenant_id','id'])->on('hostel_fee_schedules')->restrictOnDelete();
   $t->uuid('finance_document_id'); $t->foreign(['tenant_id','finance_document_id'])->references(['tenant_id','id'])->on('finance_documents')->restrictOnDelete();
   $t->string('period_key',24); $t->string('request_fingerprint',64); $t->foreignUuid('issued_by')->constrained('users')->restrictOnDelete();
   $t->timestampTz('created_at'); $t->unique(['tenant_id','hostel_allocation_id','period_key']); $t->unique(['tenant_id','finance_document_id']);
  });
  Schema::create('hostel_fee_payments', function(Blueprint $t): void {
   $t->uuid('id')->primary(); $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
   $t->uuid('hostel_fee_charge_id'); $t->foreign(['tenant_id','hostel_fee_charge_id'])->references(['tenant_id','id'])->on('hostel_fee_charges')->restrictOnDelete();
   $t->foreignUuid('finance_payment_id')->constrained()->restrictOnDelete(); $t->string('request_key_hash',64); $t->string('request_fingerprint',64);
   $t->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete(); $t->timestampTz('created_at');
   $t->unique(['tenant_id','request_key_hash']); $t->unique(['tenant_id','finance_payment_id']);
  });
  foreach(['hostel_fee_schedules','hostel_fee_charges','hostel_fee_payments'] as $table) {
   DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY"); DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
   DB::statement("CREATE POLICY tenant_isolation ON {$table} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
  }
 }
 public function down(): void {
  Schema::dropIfExists('hostel_fee_payments'); Schema::dropIfExists('hostel_fee_charges'); Schema::dropIfExists('hostel_fee_schedules');
  Schema::table('finance_documents', fn(Blueprint $t) => $t->dropUnique('finance_documents_tenant_id_unique'));
  Schema::table('hostel_allocations', fn(Blueprint $t) => $t->dropUnique('hostel_allocations_tenant_id_unique'));
  Schema::table('fee_plans', fn(Blueprint $t) => $t->dropUnique('fee_plans_tenant_id_unique'));
 }
};