<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_bank_item_results', function (Blueprint $table): void {
            $table->index(['tenant_id', 'institution_id', 'assembly_id', 'item_id', 'selected_index'], 'qb_item_analysis_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::table('question_bank_item_results', function (Blueprint $table): void {
            $table->dropIndex('qb_item_analysis_scope_idx');
        });
    }
};
