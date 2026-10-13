<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Global intake, not a tenant table. No school/guardian/student data
        // is created by an anonymous application.
        Schema::create('school_signup_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('request_key_hash', 64)->unique();
            $table->char('request_fingerprint', 64);
            $table->char('tracking_token_hash', 64)->unique();
            $table->string('school_name', 180);
            $table->string('campus_name', 180);
            $table->string('city', 120);
            $table->string('school_level', 30);
            $table->text('owner_name_ciphertext');
            $table->text('owner_email_ciphertext');
            $table->char('owner_email_hash', 64)->index();
            $table->string('status', 24)->default('submitted')->index();
            $table->timestampTz('consent_accepted_at');
            $table->foreignUuid('provisioned_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_signup_requests');
    }
};
