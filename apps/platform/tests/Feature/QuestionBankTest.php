<?php

use App\Domain\Learning\Models\QuestionBankItem;
use App\Domain\Sis\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('starts empty, authors items, rejects self approval and binds exact replay', function (): void {
    $c = runtimeTenantContext('question-bank-author');
    $base = '/api/v1/question-bank/';
    $h = [...$c['headers'], 'Idempotency-Key' => 'question-bank-author-1'];
    $this->getJson($base.'items', $h)->assertOk()->assertJsonPath('meta.total', 0);
    $payload = ['title' => 'Addition', 'prompt' => 'Two plus two?', 'options' => ['Three', 'Four'], 'correct_index' => 1, 'difficulty' => 'easy'];
    $id = $this->postJson($base.'items', $payload, $h)->assertCreated()->assertJsonMissingPath('data.correct_index')->json('data.id');
    $this->postJson($base.'items', $payload, $h)->assertOk()->assertJsonPath('data.id', $id);
    $this->postJson($base.'items', [...$payload, 'title' => 'Changed'], $h)->assertUnprocessable();
    $this->postJson($base.'items/'.$id.'/transitions', ['status' => 'in_review'], $h)->assertOk();
    $this->postJson($base.'items/'.$id.'/transitions', ['status' => 'approved'], $h)->assertUnprocessable();
    activateTestTenantContext($c);
    expect(DB::table('question_bank_items')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'question_bank.items.created')->count())->toBe(1);
});

it('rejects foreign item transitions and unauthorized bank access', function (): void {
    $a = runtimeTenantContext('question-bank-a');
    $item = QuestionBankItem::query()->create(['institution_id' => $a['institution_id'], 'title' => 'Synthetic', 'prompt' => 'Prompt', 'options' => ['A', 'B'], 'correct_index' => 0, 'difficulty' => 'easy', 'status' => 'draft', 'created_by' => $a['actor']->getKey(), 'request_key' => hash('sha256', 'a'), 'request_checksum' => hash('sha256', 'b')]);
    $b = runtimeTenantContext('question-bank-b');
    $h = [...$b['headers'], 'Idempotency-Key' => 'question-bank-foreign'];
    expect(DB::table('question_bank_items')->count())->toBe(0);
    $this->postJson('/api/v1/question-bank/items/'.$item->getKey().'/transitions', ['status' => 'in_review'], $h)->assertNotFound();
    activateTestTenantContext($b);
    DB::table('tenant_memberships')->where('user_id', $b['actor']->getKey())->update(['permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/question-bank/items', $h)->assertForbidden();
    $this->postJson('/api/v1/question-bank/assemblies', [], $h)->assertForbidden();
});

it('validates blueprint quotas and refuses unavailable quiz or item evidence', function (): void {
    $c = runtimeTenantContext('question-bank-blueprint');
    $base = '/api/v1/question-bank/';
    $h = [...$c['headers'], 'Idempotency-Key' => 'question-bank-blueprint'];
    $this->postJson($base.'blueprints', ['title' => 'Empty', 'quotas' => ['easy' => 0, 'medium' => 0, 'hard' => 0]], $h)->assertUnprocessable();
    $id = $this->postJson($base.'blueprints', ['title' => 'One item', 'quotas' => ['easy' => 1, 'medium' => 0, 'hard' => 0]], $h)->assertCreated()->json('data.id');
    $this->postJson($base.'assemblies', ['blueprint_id' => $id, 'quiz_id' => (string) Str::uuid7()], $h)->assertUnprocessable();
    $this->postJson($base.'item-results', ['assembly_id' => (string) Str::uuid7(), 'attempt_id' => (string) Str::uuid7(), 'item_id' => (string) Str::uuid7(), 'selected_index' => 0], $h)->assertUnprocessable();
});

it('records submitted-attempt item evidence and reports observed facility analysis', function (): void {
    $c = runtimeTenantContext('question-bank-analysis');
    $base = '/api/v1/question-bank/';
    $headers = [...$c['headers'], 'Idempotency-Key' => 'question-bank-analysis-01'];
    $sessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $c['tenant_id'],
        'institution_id' => $c['institution_id'],
        'campus_id' => $c['campus_id'],
        'code' => 'QB-2026',
        'name' => 'Question Bank Test Session',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $courseId = (string) Str::uuid7();
    DB::table('lms_courses')->insert([
        'id' => $courseId,
        'tenant_id' => $c['tenant_id'],
        'institution_id' => $c['institution_id'],
        'campus_id' => $c['campus_id'],
        'academic_session_id' => $sessionId,
        'code' => 'QB-COURSE',
        'title' => 'Question Bank Course',
        'version' => 1,
        'status' => 'draft',
        'completion_policy' => json_encode([], JSON_THROW_ON_ERROR),
        'standards' => json_encode([], JSON_THROW_ON_ERROR),
        'created_by' => $c['actor']->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $quizId = (string) Str::uuid7();
    DB::table('lms_quizzes')->insert([
        'id' => $quizId,
        'tenant_id' => $c['tenant_id'],
        'lms_course_id' => $courseId,
        'title' => 'Question Bank Quiz',
        'attempt_limit' => 3,
        'pass_basis_points' => 5000,
        'randomize_questions' => false,
        'question_bank_checksum' => hash('sha256', 'empty'),
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $student = Student::query()->create([
        'institution_id' => $c['institution_id'],
        'student_number' => 'QB-ANALYSIS-001',
        'given_name' => 'Synthetic',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    $itemId = $this->postJson($base.'items', [
        'title' => 'Two plus two',
        'prompt' => 'What is two plus two?',
        'options' => ['Three', 'Four'],
        'correct_index' => 1,
        'difficulty' => 'easy',
    ], $headers)->assertCreated()->json('data.id');
    activateTestTenantContext($c);
    DB::table('question_bank_items')->where('id', $itemId)->update(['status' => 'approved']);

    $blueprintId = $this->postJson($base.'blueprints', [
        'title' => 'One easy question',
        'quotas' => ['easy' => 1, 'medium' => 0, 'hard' => 0],
    ], $headers)->assertCreated()->json('data.id');
    $assemblyId = $this->postJson($base.'assemblies', [
        'blueprint_id' => $blueprintId,
        'quiz_id' => $quizId,
    ], $headers)->assertCreated()->json('data.id');

    activateTestTenantContext($c);
    DB::table('lms_quizzes')->where('id', $quizId)->update(['status' => 'published']);
    DB::table('lms_enrollments')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $c['tenant_id'],
        'institution_id' => $c['institution_id'],
        'campus_id' => $c['campus_id'],
        'academic_session_id' => $sessionId,
        'lms_course_id' => $courseId,
        'student_id' => $student->getKey(),
        'enrollment_key' => 'test-fixture-only-enrollment',
        'status' => 'active',
        'enrolled_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $attemptPath = '/api/v1/lms/quizzes/'.$quizId.'/attempts';
    $payload = [
        'student_id' => $student->getKey(),
        'attempt_number' => 1,
        'idempotency_key' => 'test-fixture-only-attempt-first',
        'started_at' => now()->subMinutes(5)->toIso8601String(),
        'answers' => [['item_id' => $itemId, 'selected_index' => 1]],
    ];
    $this->postJson($attemptPath, [...$payload, 'score_basis_points' => 0], $headers)->assertUnprocessable();
    $this->postJson($attemptPath, [...$payload, 'response_checksum' => hash('sha256', 'test fixture')], $headers)->assertUnprocessable();
    $adapterPayload = $payload;
    unset($adapterPayload['answers']);
    $this->postJson($attemptPath, [...$adapterPayload, 'score_basis_points' => 10000, 'response_checksum' => hash('sha256', 'test fixture')], $headers)->assertUnprocessable();
    $this->postJson($attemptPath, [...$payload, 'answers' => [['item_id' => $itemId, 'selected_index' => 9]]], $headers)->assertUnprocessable();
    $this->postJson($attemptPath, [...$payload, 'answers' => [['item_id' => (string) Str::uuid7(), 'selected_index' => 0]]], $headers)->assertUnprocessable();
    $first = $this->postJson($attemptPath, $payload, $headers)->assertCreated()->assertJsonPath('data.score_basis_points', 10000)->json('data.id');
    $this->postJson($attemptPath, $payload, $headers)->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('meta.replayed', true);

    $this->getJson($base.'assemblies/'.$assemblyId.'/analysis', $headers)
        ->assertOk()
        ->assertJsonPath('data.0.observed_count', 1)
        ->assertJsonPath('data.0.option_counts.0.selected_index', 0)
        ->assertJsonPath('data.0.option_counts.0.count', 0)
        ->assertJsonPath('data.0.option_counts.1.selected_index', 1)
        ->assertJsonPath('data.0.option_counts.1.count', 1);

    $this->postJson($attemptPath, [...$payload, 'answers' => [['item_id' => $itemId, 'selected_index' => 0]]], $headers)->assertUnprocessable();
    $this->postJson($attemptPath, [...$payload, 'attempt_number' => 2, 'idempotency_key' => 'test-fixture-only-attempt-second', 'answers' => [['item_id' => $itemId, 'selected_index' => 0]]], $headers)
        ->assertCreated()->assertJsonPath('data.score_basis_points', 0);
    $this->postJson($attemptPath, [...$payload, 'attempt_number' => 3, 'idempotency_key' => 'test-fixture-only-attempt-third', 'answers' => [['item_id' => $itemId, 'selected_index' => 1]]], $headers)
        ->assertCreated()->assertJsonPath('data.score_basis_points', 10000);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson($base.'assemblies/'.$assemblyId.'/analysis', $headers)
        ->assertOk()
        ->assertJsonPath('data.0.item_id', $itemId)
        ->assertJsonPath('data.0.observed_count', 3)
        ->assertJsonPath('data.0.correct_count', 2)
        ->assertJsonPath('data.0.facility_basis_points', 6667)
        ->assertJsonPath('data.0.unverified_count', 0)
        ->assertJsonPath('data.0.selection_observed_count', 3)
        ->assertJsonPath('data.0.selection_unavailable_count', 0)
        ->assertJsonPath('data.0.option_counts.0.selected_index', 0)
        ->assertJsonPath('data.0.option_counts.0.count', 1)
        ->assertJsonPath('data.0.option_counts.1.selected_index', 1)
        ->assertJsonPath('data.0.option_counts.1.count', 2)
        ->assertJsonPath('meta.source', 'server_scored_item_evidence')
        ->assertJsonPath('meta.aggregate_quiz_scores_used', false);
    $analysisQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'question_bank_item_results'));
    DB::disableQueryLog();
    expect($analysisQueries)->toHaveCount(1)
        ->and(strtolower((string) $analysisQueries->first()['query']))->toContain('group by');
    activateTestTenantContext($c);
    expect(DB::table('lms_quiz_attempts')->where('lms_quiz_id', $quizId)->count())->toBe(3)
        ->and(DB::table('question_bank_item_results')->where('assembly_id', $assemblyId)->where('source', 'server_scored')->count())->toBe(3);

    // A submitted attempt predating verified scoring has no authenticated item evidence.
    $historicalAttemptId = (string) Str::uuid7();
    DB::table('lms_quiz_attempts')->insert([
        'id' => $historicalAttemptId,
        'tenant_id' => $c['tenant_id'],
        'lms_quiz_id' => $quizId,
        'student_id' => $student->getKey(),
        'attempt_number' => 4,
        'idempotency_key' => (string) Str::uuid7(),
        'status' => 'submitted',
        'response_checksum' => hash('sha256', 'historical fixture'),
        'score_basis_points' => 10000,
        'started_at' => now()->subMinutes(10),
        'submitted_at' => now()->subMinutes(9),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->postJson($base.'item-results', [
        'assembly_id' => $assemblyId,
        'attempt_id' => $historicalAttemptId,
        'item_id' => $itemId,
        'selected_index' => 1,
        'source' => 'server_scored',
    ], [...$headers, 'Idempotency-Key' => (string) Str::uuid7()])
        ->assertCreated()->assertJsonPath('data.source', 'unverified');
    $this->getJson($base.'assemblies/'.$assemblyId.'/analysis', $headers)
        ->assertOk()
        ->assertJsonPath('data.0.observed_count', 3)
        ->assertJsonPath('data.0.correct_count', 2)
        ->assertJsonPath('data.0.unverified_count', 1)
        ->assertJsonPath('data.0.facility_basis_points', 6667)
        ->assertJsonPath('data.0.selection_observed_count', 3)
        ->assertJsonPath('data.0.option_counts.0.selected_index', 0)
        ->assertJsonPath('data.0.option_counts.0.count', 1)
        ->assertJsonPath('data.0.option_counts.1.selected_index', 1)
        ->assertJsonPath('data.0.option_counts.1.count', 2);

    activateTestTenantContext($c);
    DB::table('question_bank_item_results')->where('assembly_id', $assemblyId)->where('source', 'server_scored')->where('selected_index', 0)->update(['selected_index' => null]);
    $this->getJson($base.'assemblies/'.$assemblyId.'/analysis', $headers)
        ->assertOk()
        ->assertJsonPath('data.0.observed_count', 3)
        ->assertJsonPath('data.0.facility_basis_points', 6667)
        ->assertJsonPath('data.0.selection_observed_count', 2)
        ->assertJsonPath('data.0.selection_unavailable_count', 1)
        ->assertJsonPath('data.0.option_counts.0.selected_index', 0)
        ->assertJsonPath('data.0.option_counts.0.count', 0)
        ->assertJsonPath('data.0.option_counts.1.selected_index', 1)
        ->assertJsonPath('data.0.option_counts.1.count', 2);
});
