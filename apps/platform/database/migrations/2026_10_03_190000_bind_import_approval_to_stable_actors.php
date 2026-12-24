<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy hashes include mutable verification timestamps. They cannot be
        // reconstructed safely; legacy staged requests must be staged again.
        Schema::table('tenant_import_templates', function (Blueprint $table): void {
            $table->char('requested_actor_hash', 64)->nullable();
            $table->char('approved_actor_hash', 64)->nullable();
        });
        Schema::table('tenant_import_batches', function (Blueprint $table): void {
            $table->char('requested_actor_hash', 64)->nullable();
        });
        Schema::table('tenant_import_batch_approvals', function (Blueprint $table): void {
            $table->char('requested_actor_hash', 64)->nullable();
            $table->char('approved_actor_hash', 64)->nullable();
        });
        Schema::table('legacy_record_links', function (Blueprint $table): void {
            $table->string('source_id', 128)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('legacy_record_links')->whereRaw('char_length(source_id) > 120')->exists()) {
            throw new LogicException('Long source references require reconciliation before this rollback.');
        }
        Schema::table('legacy_record_links', function (Blueprint $table): void {
            $table->string('source_id', 120)->change();
        });
        Schema::table('tenant_import_batch_approvals', function (Blueprint $table): void {
            $table->dropColumn(['requested_actor_hash', 'approved_actor_hash']);
        });
        Schema::table('tenant_import_batches', function (Blueprint $table): void {
            $table->dropColumn('requested_actor_hash');
        });
        Schema::table('tenant_import_templates', function (Blueprint $table): void {
            $table->dropColumn(['requested_actor_hash', 'approved_actor_hash']);
        });
    }
};
