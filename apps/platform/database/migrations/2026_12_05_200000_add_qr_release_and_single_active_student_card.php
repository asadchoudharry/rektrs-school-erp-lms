<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('student_digital_id_cards', function (Blueprint $table): void {
            $table->string('status', 24)->nullable();
            $table->timestampTz('replaced_at')->nullable();
            $table->foreignUuid('replaced_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('qr_released_at')->nullable();
            $table->foreignUuid('qr_released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('qr_release_request_hash', 64)->nullable();
            $table->unique(['tenant_id', 'qr_release_request_hash'], 'student_digital_id_qr_release_request_unique');
        });

        DB::statement(<<<'SQL'
            WITH ranked_cards AS (
                SELECT id,
                       row_number() OVER (
                           PARTITION BY tenant_id, institution_id, student_id
                           ORDER BY created_at DESC, id DESC
                       ) AS card_rank
                FROM student_digital_id_cards
            )
            UPDATE student_digital_id_cards AS cards
            SET status = CASE WHEN ranked_cards.card_rank = 1 THEN 'active' ELSE 'replaced' END
            FROM ranked_cards
            WHERE cards.id = ranked_cards.id
        SQL);

        DB::statement("ALTER TABLE student_digital_id_cards ALTER COLUMN status SET DEFAULT 'active'");
        DB::statement('ALTER TABLE student_digital_id_cards ALTER COLUMN status SET NOT NULL');
        DB::statement('CREATE INDEX student_digital_id_cards_status_index ON student_digital_id_cards (status)');
        DB::statement("CREATE UNIQUE INDEX student_digital_id_one_active_per_student ON student_digital_id_cards (tenant_id, institution_id, student_id) WHERE status = 'active'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_digital_id_one_active_per_student');
        DB::statement('DROP INDEX IF EXISTS student_digital_id_cards_status_index');

        Schema::table('student_digital_id_cards', function (Blueprint $table): void {
            $table->dropUnique('student_digital_id_qr_release_request_unique');
            $table->dropConstrainedForeignId('qr_released_by');
            $table->dropColumn(['status', 'replaced_at', 'qr_released_at', 'qr_release_request_hash']);
            $table->dropConstrainedForeignId('replaced_by');
        });
    }
};
