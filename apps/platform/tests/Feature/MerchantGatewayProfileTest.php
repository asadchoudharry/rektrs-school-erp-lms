<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates disabled merchant profiles, replays and rejects drift', function (): void {
    $scope = runtimeTenantContext('merchant-profile-create');
    $url = '/api/v1/finance/gateway-profiles';
    $input = ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['USD', 'PKR']];
    $first = $this->postJson($url, $input, $scope['headers'])->assertCreated()
        ->assertJsonPath('data.status', 'disabled')->assertJsonPath('meta.replayed', false)
        ->assertJsonMissingPath('data.secret_reference')->assertJsonMissingPath('data.merchant_reference_hash');
    $this->postJson($url, [...$input, 'allowed_currencies' => ['PKR', 'USD']], $scope['headers'])
        ->assertOk()->assertJsonPath('meta.replayed', true)->assertJsonPath('data.id', $first->json('data.id'));
    $this->postJson($url, [...$input, 'allowed_currencies' => ['EUR']], $scope['headers'])->assertConflict();
    $this->getJson($url, $scope['headers'])->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.secret_reference');
    $this->postJson($url.'/'.$first->json('data.id').'/transitions', [
        'operation' => 'verify', 'configuration_version' => 1,
    ], $scope['headers'])->assertUnprocessable();
});

it('rejects production merchant profiles', function (): void {
    $scope = runtimeTenantContext('merchant-profile-denial');
    $this->postJson('/api/v1/finance/gateway-profiles', [
        'provider' => 'stripe', 'mode' => 'production', 'allowed_currencies' => ['PKR'],
    ], $scope['headers'])->assertUnprocessable();
});

it('does not list or transition another tenant merchant profile', function (): void {
    $a = runtimeTenantContext('merchant-profile-a');
    $url = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($url, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $a['headers'])
        ->assertCreated()->json('data.id');
    $b = runtimeTenantContext('merchant-profile-b');
    $this->getJson($url, $b['headers'])->assertOk()->assertJsonCount(0, 'data');
    $this->postJson($url.'/'.$id.'/transitions', ['operation' => 'disable', 'configuration_version' => 1], $b['headers'])->assertNotFound();
});


it('accepts only catalog providers and sandbox mode with selected ISO currency codes', function (): void {
    $scope = runtimeTenantContext('merchant-profile-selection-validation');
    $url = '/api/v1/finance/gateway-profiles';

    foreach (['jazzcash', 'easypaisa', 'stripe', 'paypal', '2checkout'] as $provider) {
        $this->postJson($url, [
            'provider' => $provider,
            'mode' => 'sandbox',
            'allowed_currencies' => ['PKR'],
        ], $scope['headers'])->assertCreated()
            ->assertJsonPath('data.provider', $provider)
            ->assertJsonPath('data.mode', 'sandbox')
            ->assertJsonPath('data.status', 'disabled')
            ->assertJsonPath('data.configuration_version', 1)
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonPath('data.credentials_configured', false)
            ->assertJsonMissingPath('data.secret_reference')
            ->assertJsonMissingPath('data.merchant_reference_hash');
    }

    $this->postJson($url, [
        'provider' => 'custom_gateway',
        'mode' => 'sandbox',
        'allowed_currencies' => ['PKR'],
    ], $scope['headers'])->assertUnprocessable();

    $this->postJson($url, [
        'provider' => 'stripe',
        'mode' => 'production',
        'allowed_currencies' => ['PKR'],
    ], $scope['headers'])->assertUnprocessable();

    $this->postJson($url, [
        'provider' => 'stripe',
        'mode' => 'sandbox',
        'allowed_currencies' => ['Pakistani Rupee'],
    ], $scope['headers'])->assertUnprocessable();
});
