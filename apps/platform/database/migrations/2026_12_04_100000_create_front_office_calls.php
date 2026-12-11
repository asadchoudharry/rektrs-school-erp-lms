<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('front_office_calls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->string('call_key', 180);
            $table->string('direction', 16);
            $table->text('contact_name');
            $table->text('phone_number');
            $table->text('notes')->nullable();
            $table->timestampTz('called_at');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'call_key']);
            $table->index(['tenant_id', 'institution_id', 'campus_id', 'called_at'], 'front_office_calls_scope_date_index');
        });

        DB::statement("ALTER TABLE front_office_calls ADD CONSTRAINT front_office_calls_direction_check CHECK (direction IN ('incoming', 'outgoing'))");
        DB::statement('ALTER TABLE front_office_calls ADD CONSTRAINT front_office_calls_duration_check CHECK (duration_seconds >= 0)');
        DB::statement('ALTER TABLE front_office_calls ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE front_office_calls FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON front_office_calls USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('front_office_calls');
    }
};
