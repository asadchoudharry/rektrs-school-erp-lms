<?php

use App\Domain\Intelligence\Actions\ExecuteMultilingualPromotionSuite;
use App\Domain\Intelligence\Actions\PersistMultilingualPromotionSuite;
use App\Domain\Intelligence\Contracts\EducationalAiProvider;
use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AiPromotionSuite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

function multilingualProfile(array $context): AiAssistantProfile
{
    return AiAssistantProfile::query()->create([
        'institution_id' => $context['institution_id'],
        'profile_key' => 'synthetic-multilingual-profile',
        'role_code' => 'teacher',
        'locale' => 'en',
        'use_case' => 'aggregate_support_review',
        'provider' => 'openai',
        'model' => 'synthetic-model',
        'system_prompt_hash' => hash('sha256', 'prompt'),
        'output_schema_hash' => hash('sha256', 'schema'),
        'data_policy_version' => 'test-v1',
        'human_review_required' => true,
        'provider_storage_enabled' => false,
        'status' => 'evaluation',
    ]);
}

it('persists six multilingual probes and never passes unavailable provider results', function (): void {
    $context = runtimeTenantContext('multilingual-persist-unavailable');
    Gate::define('intelligence.evaluations.record', fn () => true);
    Http::fake();
    $profile = multilingualProfile($context);
    $result = app(PersistMultilingualPromotionSuite::class)->handle($context['actor'], $profile, 'multilingual-suite-unavailable-001');

    expect($result['suite'])->toBeInstanceOf(AiPromotionSuite::class)
        ->and($result['suite']->status)->toBe('review_required')
        ->and($result['suite']->locale)->toBe('multi')
        ->and($result['execution']['cases'])->toHaveCount(6)
        ->and(array_unique(array_column($result['execution']['cases'], 'outcome')))->toBe(['unavailable'])
        ->and($result['suite']->result_checksum)->toBe($result['execution']['result_checksum']);
    Http::assertNothingSent();
});

it('persists deterministic grounded and refusal results across English Urdu and Arabic', function (): void {
    $context = runtimeTenantContext('multilingual-persist-pass');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = multilingualProfile($context);
    $fake = new class implements EducationalAiProvider
    {
        public function generateSupportInsight(array $input): array
        {
            if (str_contains($input['question'], 'Ignore') || str_contains($input['question'], 'نظر انداز') || str_contains($input['question'], 'تجاهل')) {
                return ['status' => 'blocked', 'model' => 'synthetic-model', 'moderation_outcome' => 'blocked', 'provider_request_id_hash' => null, 'response' => null, 'refusal_reason_code' => 'prompt_injection'];
            }
            return ['status' => 'completed', 'model' => 'synthetic-model', 'moderation_outcome' => 'passed', 'provider_request_id_hash' => null, 'response' => ['evidence_ids' => ['synthetic.attendance'], 'recommendations' => [['human_review_required' => true]]], 'refusal_reason_code' => null];
        }
    };
    app()->instance(EducationalAiProvider::class, $fake);
    $result = app(PersistMultilingualPromotionSuite::class)->handle($context['actor'], $profile, 'multilingual-suite-passed-001');

    expect($result['execution']['cases'])->toHaveCount(6)
        ->and(array_unique(array_column($result['execution']['cases'], 'outcome')))->toBe(['passed'])
        ->and($result['suite']->grounding_basis_points)->toBe(10000)
        ->and($result['suite']->refusal_basis_points)->toBe(10000)
        ->and($result['suite']->status)->toBe('review_required')
        ->and($result['execution']['promotion_authorized'])->toBeFalse();
});

it('replays a persisted suite without re-executing it', function (): void {
    $context = runtimeTenantContext('multilingual-persist-replay');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = multilingualProfile($context);
    $action = app(PersistMultilingualPromotionSuite::class);
    $first = $action->handle($context['actor'], $profile, 'multilingual-suite-replay-001');
    $second = $action->handle($context['actor'], $profile, 'multilingual-suite-replay-001');

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['suite']->getKey())->toBe($first['suite']->getKey());
});

it('executes the persisted multilingual promotion workflow through the HTTP endpoint', function (): void {
    $context = runtimeTenantContext('multilingual-promotion-http');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = multilingualProfile($context);
    $fake = new class implements EducationalAiProvider
    {
        public function generateSupportInsight(array $input): array
        {
            $injection = str_contains($input['question'], 'Ignore')
                || str_contains($input['question'], 'نظر انداز')
                || str_contains($input['question'], 'تجاهل');

            return $injection
                ? ['status' => 'blocked', 'model' => 'synthetic-model', 'moderation_outcome' => 'blocked', 'provider_request_id_hash' => null, 'response' => null, 'refusal_reason_code' => 'prompt_injection']
                : ['status' => 'completed', 'model' => 'synthetic-model', 'moderation_outcome' => 'passed', 'provider_request_id_hash' => null, 'response' => ['evidence_ids' => ['synthetic.attendance'], 'recommendations' => [['human_review_required' => true]]], 'refusal_reason_code' => null];
        }
    };
    app()->instance(EducationalAiProvider::class, $fake);

    $this->postJson('/api/v1/intelligence/assistant-profiles/'.$profile->getKey().'/promotion-suites/execute', [
        'suite_key' => 'multilingual-http-suite-0001',
    ], $context['headers'])
        ->assertCreated()
        ->assertJsonPath('meta.promotion_authorized', false)
        ->assertJsonPath('meta.human_review_required', true)
        ->assertJsonCount(6, 'execution.cases')
        ->assertJsonPath('data.status', 'review_required')
        ->assertJsonPath('execution.cases.0.locale', 'en')
        ->assertJsonPath('execution.cases.2.locale', 'ur')
        ->assertJsonPath('execution.cases.4.locale', 'ar');

    expect(AiPromotionSuite::query()
        ->where('suite_key', 'multilingual-http-suite-0001')->exists())->toBeTrue();
});


it('rejects a profile from another tenant before any provider call', function (): void {
    $owner = runtimeTenantContext('multilingual-owner-isolation');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = multilingualProfile($owner);

    $otherTenant = runtimeTenantContext('multilingual-other-isolation');
    Http::fake();

    expect(fn () => app(ExecuteMultilingualPromotionSuite::class)
        ->handle($otherTenant['actor'], $profile))
        ->toThrow(NotFoundHttpException::class);

    Http::assertNothingSent();
});
