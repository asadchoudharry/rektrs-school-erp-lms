<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('platform_role')->nullable()->index();
            $table->rememberToken();
            $table->timestampsTz();
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->jsonb('billing_intervals')->default('{}');
            $table->jsonb('features')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->boolean('is_active')->default(true)->index();
            $table->timestampsTz();
        });

        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained()->restrictOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('legal_name', 180);
            $table->string('status', 24)->index();
            $table->string('data_region', 32);
            $table->char('currency', 3);
            $table->string('locale', 12);
            $table->string('timezone', 64);
            $table->timestampTz('trial_ends_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('institutions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('status', 24)->index();
            $table->string('timezone', 64);
            $table->string('locale', 12);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'name']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('campuses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('code', 30);
            $table->string('status', 24)->index();
            $table->string('timezone', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'institution_id', 'status']);
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained()->restrictOnDelete();
            $table->string('provider', 32)->nullable();
            $table->string('provider_customer_id')->nullable();
            $table->string('provider_subscription_id')->nullable();
            $table->string('status', 32)->index();
            $table->string('cycle', 16);
            $table->unsignedInteger('seats')->default(1);
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('trial_ends_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status']);
            $table->unique(['provider', 'provider_subscription_id']);
        });

        Schema::create('feature_entitlements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key', 120);
            $table->boolean('enabled')->default(false);
            $table->string('source', 24);
            $table->jsonb('limits')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'feature_key']);
        });

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 160)->index();
            $table->string('aggregate_type', 100);
            $table->uuid('aggregate_id')->nullable();
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('occurred_at')->index();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('scope', 120);
            $table->char('key_hash', 64);
            $table->string('resource_type', 80)->nullable();
            $table->uuid('resource_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('expires_at')->index();
            $table->unique(['scope', 'key_hash']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'institutions',
                'campuses',
                'subscriptions',
                'feature_entitlements',
                'audit_events',
            ] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement(
                    "CREATE POLICY tenant_isolation ON {$table} ".
                    "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
                    "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('feature_entitlements');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('campuses');
        Schema::dropIfExists('institutions');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('users');
    }
};
