<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lms_quizzes', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'qb_quiz_scope_unique');
        });
        Schema::table('lms_quiz_attempts', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'lms_quiz_id', 'id'], 'qb_attempt_scope_unique');
        });

        foreach (['question_bank_items', 'question_bank_blueprints', 'question_bank_assemblies', 'question_bank_item_results'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->uuid('id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('institution_id');
                $table->string('request_key', 64);
                $table->string('request_checksum', 64);
                $table->timestampsTz();
                $table->unique(['tenant_id', 'institution_id', 'id'], $name.'_scope');
                $table->unique(['tenant_id', 'institution_id', 'request_key'], $name.'_request');
                $table->foreign(['tenant_id', 'institution_id'], $name.'_institution_fk')->references(['tenant_id', 'id'])->on('institutions')->restrictOnDelete();

                if ($name === 'question_bank_items') {
                    $table->string('title', 180);
                    $table->text('prompt');
                    $table->jsonb('options');
                    $table->unsignedSmallInteger('correct_index');
                    $table->string('difficulty', 16);
                    $table->string('status', 24)->default('draft');
                    $table->uuid('created_by');
                } elseif ($name === 'question_bank_blueprints') {
                    $table->string('title', 180);
                    $table->jsonb('quotas');
                } elseif ($name === 'question_bank_assemblies') {
                    $table->uuid('blueprint_id');
                    $table->uuid('quiz_id');
                    $table->jsonb('item_ids');
                    $table->string('content_checksum', 64);
                    $table->unique(['tenant_id', 'quiz_id']);
                    $table->unique(['tenant_id', 'institution_id', 'quiz_id', 'id'], 'qb_assembly_quiz_scope');
                    $table->foreign(['tenant_id', 'institution_id', 'blueprint_id'], 'qb_assembly_blueprint_fk')->references(['tenant_id', 'institution_id', 'id'])->on('question_bank_blueprints')->restrictOnDelete();
                    $table->foreign(['tenant_id', 'quiz_id'], 'qb_assembly_quiz_fk')->references(['tenant_id', 'id'])->on('lms_quizzes')->restrictOnDelete();
                } else {
                    $table->uuid('assembly_id');
                    $table->uuid('quiz_id');
                    $table->uuid('attempt_id');
                    $table->uuid('item_id');
                    $table->boolean('correct');
                    $table->unique(['tenant_id', 'attempt_id', 'item_id'], 'qb_result_identity');
                    $table->foreign(['tenant_id', 'institution_id', 'quiz_id', 'assembly_id'], 'qb_result_assembly_fk')->references(['tenant_id', 'institution_id', 'quiz_id', 'id'])->on('question_bank_assemblies')->restrictOnDelete();
                    $table->foreign(['tenant_id', 'quiz_id', 'attempt_id'], 'qb_result_attempt_fk')->references(['tenant_id', 'lms_quiz_id', 'id'])->on('lms_quiz_attempts')->restrictOnDelete();
                    $table->foreign(['tenant_id', 'institution_id', 'item_id'], 'qb_result_item_fk')->references(['tenant_id', 'institution_id', 'id'])->on('question_bank_items')->restrictOnDelete();
                }
            });
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$name} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$name} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        }
        DB::statement("ALTER TABLE question_bank_items ADD CHECK (status IN ('draft', 'in_review', 'approved', 'retired'))");
        DB::statement("ALTER TABLE question_bank_items ADD CHECK (difficulty IN ('easy', 'medium', 'hard') AND correct_index >= 0 AND correct_index < jsonb_array_length(options))");
    }

    public function down(): void
    {
        foreach (['question_bank_item_results', 'question_bank_assemblies', 'question_bank_blueprints', 'question_bank_items'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('lms_quiz_attempts', function (Blueprint $table): void {
            $table->dropUnique('qb_attempt_scope_unique');
        });
        Schema::table('lms_quizzes', function (Blueprint $table): void {
            $table->dropUnique('qb_quiz_scope_unique');
        });
    }
};
