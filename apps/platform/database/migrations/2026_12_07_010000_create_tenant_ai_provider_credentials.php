<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_provider_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('provider_key', 48);
            $table->string('model_key', 80);
            $table->text('encrypted_credentials');
            $table->string('credential_fingerprint', 16);
            $table->unsignedInteger('configuration_version')->default(1);
            $table->string('status', 40)->default('pending_free_tier_verification');
            $table->foreignUuid('configured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'provider_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_provider_credentials ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE ai_provider_credentials FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY tenant_isolation ON ai_provider_credentials USING ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text)) WITH CHECK ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_provider_credentials');
    }
};
