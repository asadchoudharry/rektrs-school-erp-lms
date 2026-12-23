<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['sports', 'teams', 'team_memberships', 'sporting_events', 'competitions', 'practice_schedules', 'team_coach_assignments', 'sport_achievements', 'sport_venues'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->softDeletesTz();
                $table->string('delete_request_key', 64)->nullable();
                $table->string('delete_request_checksum', 64)->nullable();
                $table->unique(['tenant_id', 'institution_id', 'delete_request_key']);
            });
        }
    }

    public function down(): void
    {
        // Enumerate tenants using the control-plane registry and retain forced RLS.
        // Locks prevent concurrent writes during the check and schema rollback.
        foreach (self::TABLES as $name) {
            DB::statement("LOCK TABLE {$name} IN ACCESS EXCLUSIVE MODE");
        }
        $previous = (string) DB::selectOne("SELECT current_setting('app.tenant_id', true) AS scope")->scope;
        try {
            foreach (DB::table('tenants')->orderBy('id')->pluck('id') as $tenant) {
                DB::select("SELECT set_config('app.tenant_id', ?, true)", [(string) $tenant]);
                foreach (self::TABLES as $name) {
                    if (DB::table($name)->whereNotNull('deleted_at')->exists()) {
                        throw new RuntimeException('Sports deletion evidence must be retained.');
                    }
                }
            }
        } finally {
            DB::select("SELECT set_config('app.tenant_id', ?, true)", [$previous]);
        }
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropUnique(['tenant_id', 'institution_id', 'delete_request_key']);
                $table->dropColumn(['deleted_at', 'delete_request_key', 'delete_request_checksum']);
            });
        }
    }
};
