<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('self_service_onboarding_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('key_hash', 64)->unique();
            $table->char('fingerprint', 64);
            $table->text('payload');
            $table->foreignUuid('tenant_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->text('claim_ciphertext')->nullable();
            $table->timestampTz('emailed_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('self_service_onboarding_requests');
    }
};
