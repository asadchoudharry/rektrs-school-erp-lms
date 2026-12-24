<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sports', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1);
        });
        Schema::create('sport_edit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('sport_id');
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->jsonb('response_body');
            $table->timestampTz('created_at');
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sport_edit_request_unique');
            $table->foreign(['tenant_id', 'institution_id', 'sport_id'], 'sport_edit_sport_fk')
                ->references(['tenant_id', 'institution_id', 'id'])->on('sports')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE sport_edit_receipts ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE sport_edit_receipts FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON sport_edit_receipts USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sport_edit_receipts');
        Schema::table('sports', function (Blueprint $table): void {
            $table->dropColumn('version');
        });
    }
};
