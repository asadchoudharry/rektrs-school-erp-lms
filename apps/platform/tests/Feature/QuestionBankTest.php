<?php

use App\Domain\Learning\Models\QuestionBankItem;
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
    $this->postJson($base.'item-results', ['assembly_id' => (string) Str::uuid7(), 'attempt_id' => (string) Str::uuid7(), 'item_id' => (string) Str::uuid7(), 'correct' => true], $h)->assertUnprocessable();
});
