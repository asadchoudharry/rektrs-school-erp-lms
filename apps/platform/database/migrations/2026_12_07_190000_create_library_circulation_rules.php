<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_circulation_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->restrictOnDelete();
            $table->uuid('library_category_id');
            $table->string('borrower_type', 24);
            $table->unsignedInteger('loan_days');
            $table->unsignedInteger('max_active_loans');
            $table->unsignedInteger('grace_days');
            $table->unsignedBigInteger('daily_fine_minor');
            $table->unsignedBigInteger('max_fine_minor');
            $table->string('currency', 3);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'campus_id', 'library_category_id', 'borrower_type'], 'library_rules_matrix_unique');
            $table->foreign(['tenant_id', 'institution_id', 'campus_id', 'library_category_id'], 'library_rules_category_fk')
                ->references(['tenant_id', 'institution_id', 'campus_id', 'id'])->on('library_categories')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE library_circulation_rules ADD CONSTRAINT library_rules_bounds CHECK (borrower_type IN ('student', 'employee', 'external_member') AND loan_days BETWEEN 1 AND 365 AND max_active_loans BETWEEN 1 AND 100 AND grace_days BETWEEN 0 AND 365 AND daily_fine_minor BETWEEN 0 AND 1000000000 AND max_fine_minor BETWEEN 0 AND 9000000000000 AND currency ~ '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE library_circulation_rules ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE library_circulation_rules FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON library_circulation_rules USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");

        Schema::table('library_loans', function (Blueprint $table): void {
            $table->jsonb('circulation_rule_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('library_loans', function (Blueprint $table): void {
            $table->dropColumn('circulation_rule_snapshot');
        });
        Schema::dropIfExists('library_circulation_rules');
    }
};
