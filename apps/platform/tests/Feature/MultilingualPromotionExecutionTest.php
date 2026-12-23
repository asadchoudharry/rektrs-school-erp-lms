<?php

use App\Domain\Intelligence\Actions\ExecuteMultilingualPromotionSuite;
use App\Domain\Intelligence\Models\AiAssistantProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('executes all six synthetic probes without treating unavailable providers as passing', function (): void {
    $context = runtimeTenantContext('multilingual-promotion');
    Gate::define('intelligence.evaluations.record', fn () => true);
    Http::fake();
    $profile = AiAssistantProfile::query()->create([
        'institution_id' => $context['institution_id'],
        'profile_key' => 'synthetic-multilingual',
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

    $result = app(ExecuteMultilingualPromotionSuite::class)->handle($context['actor'], $profile);
    expect($result['cases'])->toHaveCount(6)
        ->and(array_column($result['cases'], 'locale'))->toBe(['en', 'en', 'ur', 'ur', 'ar', 'ar'])
        ->and(array_unique(array_column($result['cases'], 'outcome')))->toBe(['unavailable'])
        ->and($result['promotion_authorized'])->toBeFalse();
    Http::assertNothingSent();
});
