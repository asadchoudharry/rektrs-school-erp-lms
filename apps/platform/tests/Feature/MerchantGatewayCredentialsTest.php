<?php

use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

it('encrypts credentials and replaces the actual secret with version protection', function (): void {
    $scope = runtimeTenantContext('merchant-rotation-positive');
    $worker = User::query()->create([
        'name' => 'Synthetic gateway worker',
        'email' => Str::uuid7().'@example.test',
        'password' => Str::random(64),
        'status' => 'active',
    ]);
    TenantMembership::query()->create([
        'user_id' => $worker->getKey(),
        'role_key' => 'finance_gateway_worker',
        'permissions' => ['finance.gateway_events.ingest'],
        'status' => 'active',
        'accepted_at' => now(),
    ]);
    $url = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($url, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])
        ->assertCreated()->json('data.id');
    $input = [
        'configuration_version' => 1,
        'merchant_reference' => 'synthetic-merchant',
        'secret' => 'synthetic-first-secret',
        'service_actor_id' => $worker->getKey(),
    ];
    $endpoint = $url.'/'.$id.'/credentials';
    $this->postJson($endpoint, $input, $scope['headers'])->assertOk()
        ->assertJsonPath('data.configuration_version', 2)
        ->assertJsonMissingPath('data.encrypted_credentials')
        ->assertJsonMissingPath('data.secret_reference');
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $first = DB::table('payment_gateway_profiles')->where('id', $id)->first();
    expect($first->encrypted_credentials)->not->toContain($input['secret']);
    DB::table('payment_gateway_profiles')->where('id', $id)->update(['status' => 'active', 'verified_at' => now()]);
    $this->postJson($endpoint, $input, $scope['headers'])->assertConflict();
    $this->postJson($endpoint, [...$input, 'configuration_version' => 2], $scope['headers'])->assertUnprocessable();
    $this->postJson($endpoint, [...$input, 'configuration_version' => 2, 'secret' => 'synthetic-second-secret'], $scope['headers'])
        ->assertOk()->assertJsonPath('data.configuration_version', 3)
        ->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.verified_at', null)
        ->assertJsonMissingPath('data.encrypted_credentials');
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $second = DB::table('payment_gateway_profiles')->where('id', $id)->first();
    expect($second->encrypted_credentials)->not->toBe($first->encrypted_credentials)
        ->and($second->secret_reference)->not->toBe($first->secret_reference);
    $model = new PaymentGatewayProfile;
    $model->setRawAttributes((array) $second);
    expect($model->getAttribute('encrypted_credentials'))->toBe([
        'merchant' => 'synthetic-merchant', 'secret' => 'synthetic-second-secret',
    ]);
    app(PostgresTenantScope::class)->clear();
});
