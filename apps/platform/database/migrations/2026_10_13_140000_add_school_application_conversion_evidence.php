<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An application is global intake, not a tenant-owned record. Keep
        // tenant_id absent so the canonical forced-RLS inventory stays exact.
        Schema::table('school_signup_requests', function (Blueprint $table): void {
            $table->char('conversion_fingerprint', 64)->nullable();
            $table->char('conversion_actor_hash', 64)->nullable();
            $table->unique('provisioned_tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('school_signup_requests', function (Blueprint $table): void {
            $table->dropUnique(['provisioned_tenant_id']);
            $table->dropColumn(['conversion_fingerprint', 'conversion_actor_hash']);
        });
    }
};
