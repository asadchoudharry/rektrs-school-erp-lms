<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role_key', 80);
            $table->jsonb('permissions')->default('[]');
            $table->string('status', 24)->index();
            $table->timestampTz('invited_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('mfa_required_at')->nullable();
            $table->timestampTz('mfa_verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'role_key', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tenant_memberships ENABLE ROW LEVEL SECURITY');
            DB::statement(
                'CREATE POLICY tenant_isolation ON tenant_memberships '.
                "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
                "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_memberships');
    }
};
