<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_badge_awards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('institution_id');
            $table->foreign(['tenant_id', 'institution_id'], 'reward_badge_awards_institution_fk')
                ->references(['tenant_id', 'id'])->on('institutions')->restrictOnDelete();
            $table->foreignUuid('campus_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('badge_definition_id')->constrained('reward_badge_definitions')->restrictOnDelete();
            $table->foreignUuid('awarded_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 250);
            $table->timestampTz('awarded_at')->useCurrent();
            $table->unique(['tenant_id', 'academic_session_id', 'student_id', 'badge_definition_id'], 'reward_badge_award_once_unique');
            $table->index(['tenant_id', 'academic_session_id', 'student_id'], 'reward_badge_awards_student_idx');
        });
        DB::statement('ALTER TABLE reward_badge_awards ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE reward_badge_awards FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON reward_badge_awards AS PERMISSIVE FOR ALL USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_badge_awards');
    }
};
