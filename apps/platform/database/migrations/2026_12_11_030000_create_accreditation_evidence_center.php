<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accreditation_evidence_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->char('idempotency_key_hash', 64);
            $table->char('payload_checksum', 64);
            $table->string('framework_code', 64);
            $table->string('standard_code', 80);
            $table->string('title', 180);
            $table->text('summary')->nullable();
            $table->foreignUuid('document_artifact_id')
                ->constrained('tenant_document_artifacts')
                ->restrictOnDelete();
            $table->char('document_checksum', 64);
            $table->unsignedSmallInteger('revision')->default(1);
            $table->string('status', 24)->index();
            $table->foreignUuid('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_code', 24)->nullable();
            $table->text('review_comment')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'idempotency_key_hash']);
            $table->index(['tenant_id', 'institution_id', 'status', 'submitted_at']);
            $table->index(['tenant_id', 'institution_id', 'framework_code', 'standard_code']);
        });

        Schema::create('accreditation_evidence_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('evidence_item_id')
                ->constrained('accreditation_evidence_items')
                ->restrictOnDelete();
            $table->char('event_key_hash', 64);
            $table->char('event_checksum', 64);
            $table->string('event_code', 64);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->unsignedSmallInteger('revision');
            $table->foreignUuid('document_artifact_id')
                ->constrained('tenant_document_artifacts')
                ->restrictOnDelete();
            $table->char('document_checksum', 64);
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('comment')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['tenant_id', 'event_key_hash']);
            $table->index(['tenant_id', 'evidence_item_id', 'occurred_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['accreditation_evidence_items', 'accreditation_evidence_events'] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement(
                    "CREATE POLICY tenant_isolation ON {$table} ".
                    "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
                    "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accreditation_evidence_events');
        Schema::dropIfExists('accreditation_evidence_items');
    }
};
