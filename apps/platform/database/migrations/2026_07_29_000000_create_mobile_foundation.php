<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_device_installations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('installation_key', 180);
            $table->string('device_reference_hash', 64);
            $table->string('device_public_key_hash', 64);
            $table->string('platform', 24);
            $table->string('app_version', 32);
            $table->string('os_version', 64);
            $table->string('attestation_status', 24)->default('pending')->index();
            $table->string('attestation_evidence_checksum', 64);
            $table->string('trust_state', 24)->default('limited')->index();
            $table->timestampTz('last_seen_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'installation_key']);
            $table->unique(['tenant_id', 'device_reference_hash']);
        });

        Schema::create('mobile_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('session_key', 180);
            $table->string('access_token_hash', 64);
            $table->string('refresh_token_hash', 64);
            $table->jsonb('scopes');
            $table->timestampTz('issued_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('refresh_expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'session_key']);
        });

        Schema::create('mobile_sync_checkpoints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('checkpoint_key', 180);
            $table->unsignedBigInteger('from_server_sequence');
            $table->unsignedBigInteger('to_server_sequence');
            $table->jsonb('collections');
            $table->unsignedInteger('change_count');
            $table->string('response_checksum', 64);
            $table->timestampTz('pulled_at');
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'checkpoint_key']);
        });

        Schema::create('mobile_sync_commands', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('command_key', 180);
            $table->string('idempotency_key', 180);
            $table->string('command_type', 100)->index();
            $table->string('aggregate_reference_hash', 64);
            $table->unsignedBigInteger('expected_version')->nullable();
            $table->string('payload_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->string('status', 24)->default('queued')->index();
            $table->unsignedBigInteger('server_sequence')->nullable();
            $table->string('rejection_code', 80)->nullable();
            $table->timestampTz('applied_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'command_key']);
            $table->unique(['tenant_id', 'idempotency_key']);
        });

        Schema::create('mobile_push_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('subscription_key', 180);
            $table->string('provider', 24);
            $table->string('token_reference_hash', 64);
            $table->string('token_secret_reference', 180);
            $table->string('consent_basis', 80);
            $table->string('locale', 12);
            $table->timeTz('quiet_hours_start')->nullable();
            $table->timeTz('quiet_hours_end')->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->timestampTz('verified_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'subscription_key']);
            $table->unique(['tenant_id', 'token_reference_hash']);
        });

        Schema::create('mobile_offline_bundles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('mobile_device_installation_id')->constrained()->cascadeOnDelete();
            $table->string('bundle_key', 180);
            $table->string('role_scope', 32);
            $table->jsonb('collections');
            $table->unsignedBigInteger('from_server_sequence');
            $table->unsignedBigInteger('to_server_sequence');
            $table->string('artifact_checksum', 64);
            $table->string('encryption_key_reference', 180);
            $table->unsignedBigInteger('byte_size');
            $table->string('status', 24)->default('ready')->index();
            $table->timestampTz('generated_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('downloaded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'bundle_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tenantTables() as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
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
        foreach (array_reverse($this->tenantTables()) as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'mobile_device_installations',
            'mobile_sessions',
            'mobile_sync_checkpoints',
            'mobile_sync_commands',
            'mobile_push_subscriptions',
            'mobile_offline_bundles',
        ];
    }
};
