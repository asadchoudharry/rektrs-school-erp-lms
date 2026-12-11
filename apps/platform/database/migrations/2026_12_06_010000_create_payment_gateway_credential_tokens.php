<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_gateway_credential_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('payment_gateway_profile_id')->constrained('payment_gateway_profiles')->cascadeOnDelete();
            $table->text('encrypted_payload');
            $table->string('status', 20)->default('active')->index();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'payment_gateway_profile_id', 'status']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_gateway_credential_tokens ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE payment_gateway_credential_tokens FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY tenant_isolation ON payment_gateway_credential_tokens USING ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text)) WITH CHECK ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_credential_tokens');
    }
};
