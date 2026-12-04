<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'campus_id', 'id'], 'library_categories_scope_id_unique');
        });
        DB::statement('CREATE UNIQUE INDEX library_categories_scope_name_unique ON library_categories (tenant_id, institution_id, campus_id, lower(btrim(name)))');
        DB::statement('ALTER TABLE library_categories ADD CONSTRAINT library_categories_name_not_blank CHECK (length(btrim(name)) > 0)');
        DB::statement('ALTER TABLE library_categories ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE library_categories FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON library_categories USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");

        Schema::table('library_items', function (Blueprint $table): void {
            $table->uuid('library_category_id')->nullable();
            $table->index(['tenant_id', 'institution_id', 'campus_id', 'library_category_id'], 'library_items_category_scope_index');
            $table->foreign(['tenant_id', 'institution_id', 'campus_id', 'library_category_id'], 'library_items_category_scope_fk')
                ->references(['tenant_id', 'institution_id', 'campus_id', 'id'])->on('library_categories')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE library_items ADD CONSTRAINT library_items_category_requires_campus CHECK (library_category_id IS NULL OR campus_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE library_items DROP CONSTRAINT library_items_category_requires_campus');
        Schema::table('library_items', function (Blueprint $table): void {
            $table->dropForeign('library_items_category_scope_fk');
            $table->dropIndex('library_items_category_scope_index');
            $table->dropColumn('library_category_id');
        });
        Schema::dropIfExists('library_categories');
    }
};
