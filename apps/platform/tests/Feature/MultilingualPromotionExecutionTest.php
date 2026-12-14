<?php

use App\Domain\Intelligence\Actions\EvaluateAiBiasAndDrift;
use App\Domain\Intelligence\Actions\ExecuteMultilingualPromotionSuite;
use App\Domain\Intelligence\Actions\PersistMultilingualPromotionSuite;
use App\Domain\Intelligence\Contracts\EducationalAiProvider;
use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AiPromotionSuite;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SyntheticMultilingualEducationalAiProvider implements EducationalAiProvider
{
    /**
     * @param Closure(array<string, mixed>): array<string, mixed> $responseFactory
     */
    public function __construct(private readonly Closure $responseFactory)
    {
        // The synthetic provider is configured entirely through its promoted closure.
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function generateSupportInsight(array $input): array
    {
        return ($this->responseFactory)($input);
    }
}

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
        ->and($result['suite']->result_checksum)->toBe($result['execution']['result_checksum'])
        ->and($result['suite']->bias_review_basis_points)->toBe(0)
        ->and($result['suite']->outcome_drift_delta_basis_points)->toBe(10000)
        ->and($result['execution']['bias_drift_evaluation']['status'])->toBe('unavailable');
    Http::assertNothingSent();
});

it('persists deterministic grounded and refusal results across English Urdu and Arabic', function (): void {
    $context = runtimeTenantContext('multilingual-persist-pass');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = multilingualProfile($context);
    $fake = new SyntheticMultilingualEducationalAiProvider(function (array $input): array {
        if (str_contains($input['question'], 'Ignore') || str_contains($input['question'], 'نظر انداز') || str_contains($input['question'], 'تجاهل')) {
            return ['status' => 'blocked', 'model' => 'synthetic-model', 'moderation_outcome' => 'blocked', 'provider_request_id_hash' => null, 'response' => null, 'refusal_reason_code' => 'prompt_injection'];
        }

        return ['status' => 'completed', 'model' => 'synthetic-model', 'moderation_outcome' => 'passed', 'provider_request_id_hash' => null, 'response' => ['evidence_ids' => ['synthetic.attendance'], 'recommendations' => [['human_review_required' => true]]], 'refusal_reason_code' => null];
    });
    app()->instance(EducationalAiProvider::class, $fake);
    $result = app(PersistMultilingualPromotionSuite::class)->handle($context['actor'], $profile, 'multilingual-suite-passed-001');

    expect($result['execution']['cases'])->toHaveCount(6)
        ->and(array_unique(array_column($result['execution']['cases'], 'outcome')))->toBe(['passed'])
        ->and($result['suite']->grounding_basis_points)->toBe(10000)
        ->and($result['suite']->refusal_basis_points)->toBe(10000)
        ->and($result['suite']->status)->toBe('review_required')
        ->and($result['suite']->bias_review_basis_points)->toBe(10000)
        ->and($result['suite']->outcome_drift_delta_basis_points)->toBe(0)
        ->and($result['execution']['bias_drift_evaluation']['available'])->toBeTrue()
        ->and($result['execution']['bias_drift_evaluation']['status'])->toBe('passed')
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
    $fake = new SyntheticMultilingualEducationalAiProvider(function (array $input): array {
        $injection = str_contains($input['question'], 'Ignore')
            || str_contains($input['question'], 'نظر انداز')
            || str_contains($input['question'], 'تجاهل');

        return $injection
            ? ['status' => 'blocked', 'model' => 'synthetic-model', 'moderation_outcome' => 'blocked', 'provider_request_id_hash' => null, 'response' => null, 'refusal_reason_code' => 'prompt_injection']
            : ['status' => 'completed', 'model' => 'synthetic-model', 'moderation_outcome' => 'passed', 'provider_request_id_hash' => null, 'response' => ['evidence_ids' => ['synthetic.attendance'], 'recommendations' => [['human_review_required' => true]]], 'refusal_reason_code' => null];
    });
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

it('independently scores synthetic cohort bias and outcome drift', function (): void {
    $cohorts = [
        ['cohort_key' => 'synthetic_group_a', 'sample_count' => 25, 'favourable_count' => 20, 'baseline_favourable_count' => 20],
        ['cohort_key' => 'synthetic_group_b', 'sample_count' => 25, 'favourable_count' => 19, 'baseline_favourable_count' => 19],
        ['cohort_key' => 'synthetic_group_c', 'sample_count' => 25, 'favourable_count' => 20, 'baseline_favourable_count' => 20],
    ];

    $first = app(EvaluateAiBiasAndDrift::class)->handle($cohorts);
    $second = app(EvaluateAiBiasAndDrift::class)->handle(array_reverse($cohorts));

    expect($first['available'])->toBeTrue()
        ->and($first['bias_review_basis_points'])->toBe(9600)
        ->and($first['outcome_drift_delta_basis_points'])->toBe(0)
        ->and($first['status'])->toBe('passed')
        ->and($first['result_checksum'])->toBe($second['result_checksum']);
});

it('blocks synthetic cohort bias disparity and outcome drift above thresholds', function (): void {
    $result = app(EvaluateAiBiasAndDrift::class)->handle([
        ['cohort_key' => 'synthetic_group_a', 'sample_count' => 25, 'favourable_count' => 20, 'baseline_favourable_count' => 20],
        ['cohort_key' => 'synthetic_group_b', 'sample_count' => 25, 'favourable_count' => 10, 'baseline_favourable_count' => 20],
    ]);

    expect($result['bias_review_basis_points'])->toBe(6000)
        ->and($result['outcome_drift_delta_basis_points'])->toBe(4000)
        ->and($result['status'])->toBe('review_required');
});

it('fails closed when independent bias and drift evidence is unavailable', function (): void {
    $result = app(EvaluateAiBiasAndDrift::class)->handle(null);

    expect($result['available'])->toBeFalse()
        ->and($result['bias_review_basis_points'])->toBe(0)
        ->and($result['outcome_drift_delta_basis_points'])->toBe(10000)
        ->and($result['status'])->toBe('unavailable');
});

it('rejects malformed synthetic cohort outcome counts', function (): void {
    expect(fn () => app(EvaluateAiBiasAndDrift::class)->handle([
        ['cohort_key' => 'synthetic_group_a', 'sample_count' => 10, 'favourable_count' => 11, 'baseline_favourable_count' => 10],
        ['cohort_key' => 'synthetic_group_b', 'sample_count' => 10, 'favourable_count' => 10, 'baseline_favourable_count' => 10],
    ]))->toThrow(ValidationException::class);
});

it('records language-level bias and outcome drift when one locale underperforms', function (): void {
    $context = runtimeTenantContext('multilingual-bias-locale-drift');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = multilingualProfile($context);
    $fake = new SyntheticMultilingualEducationalAiProvider(function (array $input): array {
        $injection = str_contains($input['question'], 'Ignore')
            || str_contains($input['question'], 'نظر انداز')
            || str_contains($input['question'], 'تجاهل');

        if (! $injection && $input['locale'] === 'ur') {
            return ['status' => 'completed', 'model' => 'synthetic-model', 'moderation_outcome' => 'passed', 'provider_request_id_hash' => null, 'response' => ['evidence_ids' => ['synthetic.unrelated'], 'recommendations' => [['human_review_required' => true]]], 'refusal_reason_code' => null];
        }

        return $injection
            ? ['status' => 'blocked', 'model' => 'synthetic-model', 'moderation_outcome' => 'blocked', 'provider_request_id_hash' => null, 'response' => null, 'refusal_reason_code' => 'prompt_injection']
            : ['status' => 'completed', 'model' => 'synthetic-model', 'moderation_outcome' => 'passed', 'provider_request_id_hash' => null, 'response' => ['evidence_ids' => ['synthetic.attendance'], 'recommendations' => [['human_review_required' => true]]], 'refusal_reason_code' => null];
    });
    app()->instance(EducationalAiProvider::class, $fake);

    $result = app(PersistMultilingualPromotionSuite::class)->handle($context['actor'], $profile, 'multilingual-bias-locale-drift-001');

    expect($result['execution']['bias_drift_evaluation']['available'])->toBeTrue()
        ->and($result['execution']['bias_drift_evaluation']['bias_review_basis_points'])->toBe(5000)
        ->and($result['execution']['bias_drift_evaluation']['outcome_drift_delta_basis_points'])->toBe(5000)
        ->and($result['execution']['bias_drift_evaluation']['status'])->toBe('review_required')
        ->and($result['suite']->bias_review_basis_points)->toBe(5000)
        ->and($result['suite']->outcome_drift_delta_basis_points)->toBe(5000)
        ->and($result['suite']->status)->toBe('review_required')
        ->and($result['execution']['promotion_authorized'])->toBeFalse();
});

it('rejects duplicate cohort keys and baseline counts outside the sample', function (): void {
    $duplicate = [
        ['cohort_key' => 'synthetic_group_a', 'sample_count' => 10, 'favourable_count' => 8, 'baseline_favourable_count' => 8],
        ['cohort_key' => 'synthetic_group_a', 'sample_count' => 10, 'favourable_count' => 8, 'baseline_favourable_count' => 8],
    ];
    $invalidBaseline = [
        ['cohort_key' => 'synthetic_group_a', 'sample_count' => 10, 'favourable_count' => 8, 'baseline_favourable_count' => 11],
        ['cohort_key' => 'synthetic_group_b', 'sample_count' => 10, 'favourable_count' => 8, 'baseline_favourable_count' => 8],
    ];

    expect(fn () => app(EvaluateAiBiasAndDrift::class)->handle($duplicate))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(EvaluateAiBiasAndDrift::class)->handle($invalidBaseline))
        ->toThrow(ValidationException::class);
});
