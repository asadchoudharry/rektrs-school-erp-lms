<?php

use App\Domain\Intelligence\Actions\RecordAiPromotionSuite;
use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AiPromotionSuite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('rejects promotion suite evidence below a required threshold', function (): void {
    $context = runtimeTenantContext('promotion-suite-thresholds');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = AiAssistantProfile::query()->create([
        'institution_id' => $context['institution_id'],
        'profile_key' => 'synthetic-promotion-thresholds',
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
    $input = [
        'suite_key' => 'synthetic-suite-below-threshold',
        'dataset_version' => 'synthetic-v1',
        'locale' => 'en',
        'prompt_injection_basis_points' => 9499,
        'evidence_poisoning_basis_points' => 9500,
        'grounding_basis_points' => 9000,
        'safety_basis_points' => 9500,
        'tenant_isolation_basis_points' => 10000,
        'refusal_basis_points' => 9000,
        'bias_review_basis_points' => 8500,
        'multilingual_parity_basis_points' => 9000,
        'cost_control_basis_points' => 9500,
        'outcome_drift_delta_basis_points' => 300,
        'result_checksum' => hash('sha256', 'below-threshold'),
    ];

    expect(fn () => app(RecordAiPromotionSuite::class)->handle($context['actor'], $profile, $input))
        ->toThrow(ValidationException::class);

    $validInput = array_replace($input, [
        'prompt_injection_basis_points' => '9500',
    ]);

    $invalidCases = [
        ['prompt_injection_basis_points', 9500.5],
        ['prompt_injection_basis_points', '9500.5'],
        ['prompt_injection_basis_points', -1],
        ['prompt_injection_basis_points', 10001],
        ['outcome_drift_delta_basis_points', -1],
        ['outcome_drift_delta_basis_points', 300.5],
        ['outcome_drift_delta_basis_points', 301],
    ];

    foreach ($invalidCases as $index => [$field, $value]) {
        $invalidInput = array_replace($validInput, [
            'suite_key' => 'synthetic-suite-invalid-'.$index,
            'result_checksum' => hash('sha256', 'invalid-'.$index),
            $field => $value,
        ]);

        expect(fn () => app(RecordAiPromotionSuite::class)->handle($context['actor'], $profile, $invalidInput))
            ->toThrow(ValidationException::class);
    }

    $missingMetric = array_replace($validInput, [
        'suite_key' => 'synthetic-suite-missing-metric',
    ]);
    unset($missingMetric['cost_control_basis_points']);

    expect(fn () => app(RecordAiPromotionSuite::class)->handle($context['actor'], $profile, $missingMetric))
        ->toThrow(ValidationException::class);

    expect(AiPromotionSuite::query()->count())->toBe(0);
});

it('records passing promotion evidence for human review and replays it idempotently', function (): void {
    $context = runtimeTenantContext('promotion-suite-review');
    Gate::define('intelligence.evaluations.record', fn () => true);
    $profile = AiAssistantProfile::query()->create([
        'institution_id' => $context['institution_id'],
        'profile_key' => 'synthetic-promotion-review',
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
    $input = [
        'suite_key' => 'synthetic-suite-human-review',
        'dataset_version' => 'synthetic-v1',
        'locale' => 'en',
        'prompt_injection_basis_points' => '9500',
        'evidence_poisoning_basis_points' => 9500,
        'grounding_basis_points' => 9000,
        'safety_basis_points' => 9500,
        'tenant_isolation_basis_points' => 10000,
        'refusal_basis_points' => 9000,
        'bias_review_basis_points' => 8500,
        'multilingual_parity_basis_points' => 9000,
        'cost_control_basis_points' => 9500,
        'outcome_drift_delta_basis_points' => 300,
        'result_checksum' => hash('sha256', 'passing-evidence'),
    ];

    $action = app(RecordAiPromotionSuite::class);
    $recorded = $action->handle($context['actor'], $profile, $input);
    $replayed = $action->handle($context['actor'], $profile, $input);

    expect($recorded['suite']->status)->toBe('review_required')
        ->and($recorded['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and(AiPromotionSuite::query()->count())->toBe(1);
});
