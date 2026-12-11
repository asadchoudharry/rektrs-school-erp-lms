<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_message_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('template_key', 120);
            $table->string('channel', 24);
            $table->text('body_encrypted');
            $table->char('content_checksum', 64);
            $table->string('status', 24)->default('draft')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'template_key', 'channel']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE communication_message_templates ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE communication_message_templates FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY tenant_isolation ON communication_message_templates USING ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text)) WITH CHECK ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_message_templates');
    }
};
