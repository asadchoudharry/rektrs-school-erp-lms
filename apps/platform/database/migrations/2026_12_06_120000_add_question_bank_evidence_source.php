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
            $table->string('source', 24)->default('unverified');
        });
        DB::statement("ALTER TABLE question_bank_item_results ADD CHECK (source IN ('unverified', 'server_scored'))");
    }

    public function down(): void
    {
        Schema::table('question_bank_item_results', function (Blueprint $table): void {
            $table->dropColumn('source');
        });
    }
};
