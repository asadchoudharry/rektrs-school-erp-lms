<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            'CREATE POLICY authenticated_user_membership_discovery ON tenant_memberships '.
            'FOR SELECT USING ('.
            "user_id::text = nullif(current_setting('app.authenticated_user_id', true), '')".
            ')',
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP POLICY IF EXISTS authenticated_user_membership_discovery ON tenant_memberships');
    }
};
