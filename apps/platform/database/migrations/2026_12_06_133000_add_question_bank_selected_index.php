<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_bank_item_results', function (Blueprint $table): void {
            $table->smallInteger('selected_index')->nullable();
        });
        DB::statement('ALTER TABLE question_bank_item_results ADD CHECK (selected_index IS NULL OR selected_index BETWEEN 0 AND 7)');
    }

    public function down(): void
    {
        Schema::table('question_bank_item_results', function (Blueprint $table): void {
            $table->dropColumn('selected_index');
        });
    }
};
