<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_point_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('campus_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('awarded_by')->constrained('users')->restrictOnDelete();
            $table->integer('points_delta');
            $table->string('reason', 250);
            $table->char('request_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'request_key_hash'], 'reward_points_request_unique');
            $table->index(['tenant_id', 'academic_session_id', 'student_id'], 'reward_points_student_idx');
        });

        DB::statement('ALTER TABLE reward_point_entries ADD CONSTRAINT reward_points_positive CHECK (points_delta BETWEEN 1 AND 1000000)');
        DB::statement('ALTER TABLE reward_point_entries ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE reward_point_entries FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON reward_point_entries USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reward_points_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    RAISE EXCEPTION 'Reward entries are immutable' USING ERRCODE = '23514';
                END IF;
                IF NOT EXISTS (
                    SELECT 1 FROM enrollments e
                    JOIN students s ON s.id = e.student_id AND s.tenant_id = e.tenant_id
                    JOIN academic_sessions a ON a.id = e.academic_session_id AND a.tenant_id = e.tenant_id
                    JOIN campuses c ON c.id = e.campus_id AND c.tenant_id = e.tenant_id
                    WHERE e.id = NEW.enrollment_id AND e.tenant_id = NEW.tenant_id
                    AND e.student_id = NEW.student_id AND e.campus_id = NEW.campus_id
                    AND e.academic_session_id = NEW.academic_session_id
                    AND s.institution_id = NEW.institution_id AND a.institution_id = NEW.institution_id
                    AND c.institution_id = NEW.institution_id AND a.campus_id = NEW.campus_id
                    AND e.status = 'active'
                ) THEN
                    RAISE EXCEPTION 'Invalid reward enrollment scope' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            DROP TRIGGER IF EXISTS reward_points_guard_row ON reward_point_entries;
            DROP TRIGGER IF EXISTS reward_points_guard_truncate ON reward_point_entries;
            CREATE TRIGGER reward_points_guard_row BEFORE INSERT OR UPDATE OR DELETE ON reward_point_entries
            FOR EACH ROW EXECUTE FUNCTION reward_points_guard();
            CREATE TRIGGER reward_points_guard_truncate BEFORE TRUNCATE ON reward_point_entries
            FOR EACH STATEMENT EXECUTE FUNCTION reward_points_guard();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_point_entries');
        DB::statement('DROP FUNCTION IF EXISTS reward_points_guard()');
    }
};
