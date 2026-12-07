<?php

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('separates authenticated teacher authoring from independent question review', function (): void {
    $scope = runtimeTenantContext('question-bank-role-acceptance');
    $teacher = $scope['actor'];
    $fixturePassword = 'TEST-ONLY-PLACEHOLDER-'.Str::random(32);
    $teacher->forceFill(['email' => 'teacher@example.com', 'password' => $fixturePassword, 'status' => 'active'])->save();
    DB::table('tenant_memberships')->where('user_id', $teacher->getKey())->update([
        'role_key' => 'teacher',
        'permissions' => json_encode(['question_bank.read', 'question_bank.author'], JSON_THROW_ON_ERROR),
    ]);
    $reviewer = User::query()->create([
        'name' => 'Synthetic Reviewer',
        'email' => 'reviewer@example.com',
        'password' => $fixturePassword,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $scope['tenant_id'],
        'user_id' => $reviewer->getKey(),
        'role_key' => 'assessment_reviewer',
        'permissions' => json_encode(['question_bank.read', 'question_bank.review', 'question_bank.assemble', 'question_bank.analysis.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();
    Auth::forgetGuards();
    $headers = $scope['headers'];
    $base = '/api/v1/question-bank/';
    $this->getJson($base.'items', $headers)->assertUnauthorized();
    $login = ['password' => $fixturePassword, 'tenant_id' => $scope['tenant_id'], 'device_name' => 'synthetic-role-test'];
    $teacherToken = $this->postJson('/api/v1/auth/tokens', [...$login, 'email' => 'teacher@example.com'])->assertCreated()->json('data.attributes.token');
    $th = [...$headers, 'Authorization' => 'Bearer '.$teacherToken, 'Idempotency-Key' => 'question-bank-teacher-role'];
    Auth::forgetGuards();
    $item = $this->postJson($base.'items', [
        'title' => 'Synthetic question', 'prompt' => 'Choose two.', 'options' => ['One', 'Two'], 'correct_index' => 1, 'difficulty' => 'easy',
    ], $th)->assertCreated()->assertJsonMissingPath('data.correct_index')->json('data.id');
    Auth::forgetGuards();
    $this->postJson($base.'items/'.$item.'/transitions', ['status' => 'in_review'], $th)->assertOk();
    Auth::forgetGuards();
    $this->getJson($base.'items/'.$item.'/review', $th)->assertForbidden();
    Auth::forgetGuards();
    $this->postJson($base.'items/'.$item.'/transitions', ['status' => 'approved'], $th)->assertForbidden();
    Auth::forgetGuards();
    $this->getJson($base.'quiz-options', $th)->assertForbidden();
    Auth::forgetGuards();
    $token = $this->postJson('/api/v1/auth/tokens', [...$login, 'email' => 'reviewer@example.com'])->assertCreated()->json('data.attributes.token');
    $ah = [...$headers, 'Authorization' => 'Bearer '.$token];
    Auth::forgetGuards();
    $this->getJson($base.'items/'.$item.'/review', $ah)->assertOk()->assertJsonPath('data.correct_index', 1);
    Auth::forgetGuards();
    $this->postJson($base.'items/'.$item.'/transitions', ['status' => 'approved'], $ah)->assertOk()->assertJsonPath('data.status', 'approved');
    Auth::forgetGuards();
    $this->getJson($base.'items/'.$item.'/review', $ah)->assertForbidden();
    Auth::forgetGuards();
    $this->getJson($base.'quiz-options', $ah)->assertOk()->assertJsonPath('meta.total', 0);
    Auth::forgetGuards();
    $this->getJson($base.'items', $ah)->assertOk()->assertJsonPath('data.0.status', 'approved')->assertJsonMissingPath('data.0.correct_index');
});
