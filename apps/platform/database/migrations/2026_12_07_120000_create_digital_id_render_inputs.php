<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digital_id_render_inputs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('render_id')->constrained('tenant_document_render_jobs')->cascadeOnDelete();
            $table->char('input_checksum', 64);
            $table->char('layout_checksum', 64);
            $table->text('encrypted_payload');
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'render_id']);
        });
        DB::statement('ALTER TABLE digital_id_render_inputs ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE digital_id_render_inputs FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON digital_id_render_inputs USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_id_render_inputs');
    }
};
