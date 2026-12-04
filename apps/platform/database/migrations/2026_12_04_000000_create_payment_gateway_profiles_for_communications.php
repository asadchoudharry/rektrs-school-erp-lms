<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_gateway_profiles')) {
            return;
        }
        Schema::create('payment_gateway_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 48);
            $table->string('mode', 16)->default('sandbox');
            $table->string('status', 24)->default('disabled')->index();
            $table->string('merchant_reference_hash', 64);
            $table->string('secret_reference', 180);
            $table->jsonb('allowed_currencies')->default('[]');
            $table->jsonb('capabilities')->default('[]');
            $table->unsignedInteger('configuration_version')->default(1);
            $table->foreignUuid('system_actor_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'provider', 'mode']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_gateway_profiles ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE payment_gateway_profiles FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY tenant_isolation ON payment_gateway_profiles USING (tenant_id::text = current_setting('app.tenant_id', true)) WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_profiles');
    }
};
