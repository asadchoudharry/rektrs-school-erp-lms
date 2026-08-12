<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('status', 24)->default('active')->index();
            $table->unsignedSmallInteger('failed_authentication_count')->default(0);
            $table->timestampTz('locked_until')->nullable()->index();
            $table->timestampTz('last_authenticated_at')->nullable();
            $table->timestampTz('credentials_changed_at')->nullable();
            $table->text('platform_mfa_secret')->nullable();
            $table->jsonb('platform_mfa_recovery_codes')->default('[]');
            $table->timestampTz('platform_mfa_verified_at')->nullable();
            $table->unsignedBigInteger('platform_mfa_last_used_step')->nullable();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuidMorphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->jsonb('abilities')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('expires_at')->nullable()->index();
            $table->timestampsTz();
        });

        Schema::create('authentication_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_context_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
            $table->string('event_type', 80)->index();
            $table->string('outcome', 24)->index();
            $table->char('email_hash', 64);
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('occurred_at')->index();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['user_id', 'occurred_at']);
            $table->index(['tenant_context_id', 'occurred_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION reject_authentication_event_mutation()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    RAISE EXCEPTION 'authentication_events are append-only';
END;
$$;
SQL);
            DB::statement(
                'CREATE TRIGGER authentication_events_append_only '.
                'BEFORE UPDATE OR DELETE ON authentication_events '.
                'FOR EACH ROW EXECUTE FUNCTION reject_authentication_event_mutation()',
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS authentication_events_append_only ON authentication_events');
            DB::statement('DROP FUNCTION IF EXISTS reject_authentication_event_mutation()');
        }

        Schema::dropIfExists('authentication_events');
        Schema::dropIfExists('personal_access_tokens');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'status',
                'failed_authentication_count',
                'locked_until',
                'last_authenticated_at',
                'credentials_changed_at',
                'platform_mfa_secret',
                'platform_mfa_recovery_codes',
                'platform_mfa_verified_at',
                'platform_mfa_last_used_step',
            ]);
        });
    }
};
