<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['student_digital_id_print_batches', 'staff_digital_id_print_batches'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->uuid('id')->primary();
                $blueprint->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
                $blueprint->char('request_hash', 64);
                $blueprint->char('fingerprint', 64);
                $blueprint->timestampsTz();
                $blueprint->unique(['tenant_id', 'request_hash']);
            });
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$table} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_digital_id_print_batches');
        Schema::dropIfExists('student_digital_id_print_batches');
    }
};
