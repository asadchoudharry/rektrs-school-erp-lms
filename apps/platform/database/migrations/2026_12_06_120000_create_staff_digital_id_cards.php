<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_digital_id_cards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('template_id')->constrained('tenant_document_templates')->restrictOnDelete();
            $table->foreignUuid('issued_by')->constrained('users')->restrictOnDelete();
            $table->date('valid_until');
            $table->string('status', 24)->default('active')->index();
            $table->timestampTz('replaced_at')->nullable();
            $table->foreignUuid('replaced_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('qr_released_at')->nullable();
            $table->foreignUuid('qr_released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('qr_release_request_hash', 64)->nullable();
            $table->unique(['tenant_id', 'qr_release_request_hash'], 'staff_id_qr_release_unique');
            $table->string('qr_token', 64)->unique();
            $table->char('request_hash', 64);
            $table->char('fingerprint', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_hash']);
            $table->index(['tenant_id', 'institution_id', 'employee_id']);
        });
        DB::statement("CREATE UNIQUE INDEX staff_id_one_active_per_employee ON staff_digital_id_cards (tenant_id, institution_id, employee_id) WHERE status = 'active'");
        Schema::create('staff_digital_id_prints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('card_id')->constrained('staff_digital_id_cards')->cascadeOnDelete();
            $table->foreignUuid('render_id')->constrained('tenant_document_render_jobs')->restrictOnDelete();
            $table->char('request_hash', 64);
            $table->foreignUuid('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_hash']);
            $table->unique('render_id');
        });
        foreach (['staff_digital_id_cards', 'staff_digital_id_prints'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$table} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_digital_id_prints');
        Schema::dropIfExists('staff_digital_id_cards');
    }
};
