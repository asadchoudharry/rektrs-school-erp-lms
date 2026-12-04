<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects a human actor as gateway worker and refuses callback admission', function (): void {
    $scope = runtimeTenantContext('merchant-credentials-denial');
    $url = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($url, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])
        ->assertCreated()->json('data.id');
    $this->postJson($url.'/'.$id.'/credentials', [
        'configuration_version' => 1,
        'merchant_reference' => 'synthetic-merchant',
        'secret' => 'synthetic-test-secret-only',
        'service_actor_id' => $scope['actor']->getKey(),
    ], $scope['headers'])->assertUnprocessable();
    $this->postJson($url.'/'.$id.'/callbacks', [
        'configuration_version' => 1, 'payload' => ['id' => 'synthetic'], 'signature' => 'invalid',
    ], $scope['headers'])->assertForbidden();
});
