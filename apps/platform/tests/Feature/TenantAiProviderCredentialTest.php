<?php

use App\Domain\Intelligence\Models\AiProviderCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

it('encrypts credentials and keeps execution disabled', function (): void {
    $c = runtimeTenantContext('ai-credential-encryption');
    Gate::define('intelligence.runtime_policies.manage', fn () => true);
    $secret = 'synthetic-only-credential-123456';
    $this->postJson('/api/v1/intelligence/provider-credentials', [
        'model_key' => 'gemini-3.1-flash-lite',
        'api_key' => $secret,
        'configuration_version' => 0,
    ], $c['headers'])->assertCreated()->assertJsonPath('data.execution_enabled', false)
        ->assertDontSee($secret);
    activateTestTenantContext($c);
    $row = DB::table('ai_provider_credentials')->first();
    expect($row)->not->toBeNull()
        ->and($row->encrypted_credentials)->not->toContain($secret);
    expect(AiProviderCredential::query()->firstOrFail()->getAttribute('encrypted_credentials'))->toBe(['api_key' => $secret]);

    $this->getJson('/api/v1/intelligence/provider-credentials', $c['headers'])
        ->assertOk()->assertJsonPath('data.configuration.execution_enabled', false)->assertDontSee($secret);
});

it('keeps credentials isolated across tenants', function (): void {
    $a = runtimeTenantContext('ai-credential-tenant-a');
    Gate::define('intelligence.runtime_policies.manage', fn () => true);
    $this->postJson('/api/v1/intelligence/provider-credentials', [
        'model_key' => 'gemini-3.1-flash-lite',
        'api_key' => 'synthetic-tenant-a-credential',
        'configuration_version' => 0,
    ], $a['headers'])->assertCreated();
    $b = runtimeTenantContext('ai-credential-tenant-b');
    $this->getJson('/api/v1/intelligence/provider-credentials', $b['headers'])
        ->assertOk()->assertJsonPath('data.configuration', null);
});

it('rejects unknown models and stale writes', function (): void {
    $c = runtimeTenantContext('ai-credential-conflict');
    Gate::define('intelligence.runtime_policies.manage', fn () => true);
    $body = ['model_key' => 'gemini-3.1-flash-lite', 'api_key' => 'synthetic-only-credential-123456', 'configuration_version' => 0];
    $this->postJson('/api/v1/intelligence/provider-credentials', [...$body, 'model_key' => 'unknown-model'], $c['headers'])->assertUnprocessable();
    $this->postJson('/api/v1/intelligence/provider-credentials', $body, $c['headers'])->assertCreated();
    $this->postJson('/api/v1/intelligence/provider-credentials', $body, $c['headers'])->assertConflict();
});

it('denies unauthorized credential management', function (): void {
    $c = runtimeTenantContext('ai-credential-denied');
    Gate::define('intelligence.runtime_policies.manage', fn () => false);
    $this->getJson('/api/v1/intelligence/provider-credentials', $c['headers'])->assertForbidden();
});
