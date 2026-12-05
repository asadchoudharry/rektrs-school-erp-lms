<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_digital_id_cards', function (Blueprint $table): void {
            $table->string('status', 24)->default('active')->index();
            $table->timestampTz('replaced_at')->nullable();
            $table->foreignUuid('replaced_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('qr_released_at')->nullable();
            $table->foreignUuid('qr_released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('qr_release_request_hash', 64)->nullable();
            $table->unique(['tenant_id', 'qr_release_request_hash'], 'student_digital_id_qr_release_request_unique');
        });
        DB::statement("CREATE UNIQUE INDEX student_digital_id_one_active_per_student ON student_digital_id_cards (tenant_id, institution_id, student_id) WHERE status = 'active'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_digital_id_one_active_per_student');
        Schema::table('student_digital_id_cards', function (Blueprint $table): void {
            $table->dropUnique('student_digital_id_qr_release_request_unique');
            $table->dropConstrainedForeignId('qr_released_by');
            $table->dropColumn(['status', 'replaced_at', 'qr_released_at', 'qr_release_request_hash']);
            $table->dropConstrainedForeignId('replaced_by');
        });
    }
};
