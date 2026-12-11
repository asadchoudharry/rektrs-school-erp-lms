<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_delivery_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('communication_delivery_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 48)->default('sendqon');
            $table->string('provider_event_id', 160);
            $table->string('provider_message_id_hash', 64);
            $table->string('status', 24)->index();
            $table->string('failure_code', 80)->nullable();
            $table->string('payload_hash', 64);
            $table->string('signature_hash', 64);
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'provider', 'provider_event_id'], 'communication_delivery_receipt_identity');
            $table->index(['tenant_id', 'communication_delivery_id'], 'communication_delivery_receipt_delivery_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE communication_delivery_receipts ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE communication_delivery_receipts FORCE ROW LEVEL SECURITY');
            DB::statement("CREATE POLICY tenant_isolation ON communication_delivery_receipts USING ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text)) WITH CHECK ((tenant_id)::text = nullif(current_setting('app.tenant_id'::text, true), ''::text))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_delivery_receipts');
    }
};
