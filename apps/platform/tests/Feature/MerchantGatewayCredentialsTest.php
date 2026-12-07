<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\IssueGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects a human actor as gateway worker and refuses callback admission', function (): void {
    $scope = runtimeTenantContext('merchant-credentials-denial');
    $url = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($url, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])
        ->assertCreated()->json('data.id');
    $this->postJson($url.'/'.$id.'/credentials', [
        'configuration_version' => 1,
        'credential_token' => (string) Str::uuid(),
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
    $firstSecret = Str::random(40);
    app(TenantContext::class)->initialize(tenantId: $scope['tenant_id'], institutionId: $scope['institution_id'], campusId: $scope['campus_id']);
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $credentialToken = app(IssueGatewayCredentialToken::class)->handle($id, 'synthetic-merchant', $firstSecret)['token'];
    $input = ['configuration_version' => 1, 'credential_token' => $credentialToken, 'service_actor_id' => $worker->getKey()];
    $endpoint = $url.'/'.$id.'/credentials';
    $this->postJson($endpoint, $input, $scope['headers'])->assertOk()
        ->assertJsonPath('data.configuration_version', 2)
        ->assertJsonMissingPath('data.encrypted_credentials')
        ->assertJsonMissingPath('data.secret_reference');
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $first = PaymentGatewayProfile::query()->findOrFail($id);
    expect(DB::table('payment_gateway_credential_tokens')->where('id', $credentialToken)->value('encrypted_payload'))->not->toContain($firstSecret);
    DB::table('payment_gateway_profiles')->where('id', $id)->update(['status' => 'active', 'verified_at' => now()]);
    $this->postJson($endpoint, $input, $scope['headers'])->assertConflict();
    $sameToken = app(IssueGatewayCredentialToken::class)->handle($id, 'synthetic-merchant', $firstSecret)['token'];
    $this->postJson($endpoint, [...$input, 'configuration_version' => 2, 'credential_token' => $sameToken], $scope['headers'])->assertUnprocessable();
    $secondSecret = Str::random(40);
    DB::table('payment_gateway_profiles')->where('id', $id)->update(['status' => 'disabled']);
    $secondToken = app(IssueGatewayCredentialToken::class)->handle($id, 'synthetic-merchant', $secondSecret)['token'];
    $this->postJson($endpoint, [...$input, 'configuration_version' => 2, 'credential_token' => $secondToken], $scope['headers'])
        ->assertOk()->assertJsonPath('data.configuration_version', 3)
        ->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.verified_at', null)
        ->assertJsonMissingPath('data.encrypted_credentials');
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $second = PaymentGatewayProfile::query()->findOrFail($id);
    expect($second->secret_reference)->toBe($secondToken)
        ->and(DB::table('payment_gateway_credential_tokens')->where('id', $credentialToken)->value('status'))->toBe('revoked');
    expect($second->getAttribute('encrypted_credentials'))->toBe([
        'merchant' => 'synthetic-merchant', 'secret' => $secondSecret,
    ]);
    app(PostgresTenantScope::class)->clear();
});

it('creates a tenant-scoped gateway actor and issues a tenant-bound least-privilege token', function (): void {
    $scope = runtimeTenantContext('gateway-service-actor');
    $base = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($base, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])->assertCreated()->json('data.id');
    app(TenantContext::class)->initialize(tenantId: $scope['tenant_id'], institutionId: $scope['institution_id'], campusId: $scope['campus_id']);
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $worker = User::query()->create(['name' => 'Gateway worker seed', 'email' => Str::uuid7().'@example.test', 'password' => Str::random(64), 'status' => 'active']);
    TenantMembership::query()->create(['user_id' => $worker->getKey(), 'role_key' => 'finance_gateway_worker', 'permissions' => ['finance.gateway_events.ingest'], 'status' => 'active', 'accepted_at' => now()]);
    $this->postJson($base.'/'.$id.'/credentials', ['configuration_version' => 1, 'credential_token' => app(IssueGatewayCredentialToken::class)->handle($id, 'placeholder-merchant', Str::random(40))['token'], 'service_actor_id' => $worker->getKey()], $scope['headers'])->assertOk();
    $issued = $this->postJson($base.'/'.$id.'/service-actors', ['configuration_version' => 2], $scope['headers'])->assertCreated()->assertJsonPath('meta.token_disclosure', 'one_time');
    $actorId = $issued->json('data.service_actor_id');
    $token = $issued->json('data.token');
    expect($token)->toBeString()->not->toBeEmpty()->and($issued->json('data.abilities'))->toContain('tenant:'.$scope['tenant_id'])->toContain('tenant:access')->toContain('finance.gateway_events.ingest');
    app(TenantContext::class)->initialize(tenantId: $scope['tenant_id'], institutionId: $scope['institution_id'], campusId: $scope['campus_id']);
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    expect(PaymentGatewayProfile::query()->findOrFail($id)->system_actor_id)->toBe($actorId)
        ->and(DB::table('tenant_memberships')->where('user_id', $actorId)->value('tenant_id'))->toBe($scope['tenant_id']);
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();
    $unbound = $this->postJson($base, ['provider' => 'paypal', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])->assertCreated()->json('data.id');
    $persisted = PersonalAccessToken::findToken($token);
    expect($persisted)->not->toBeNull()->and($persisted->tokenable_id)->toBe($actorId);
    $this->app['auth']->forgetGuards();
    Sanctum::actingAs(User::query()->findOrFail($actorId), $issued->json('data.abilities'));
    $this->postJson($base.'/'.$unbound.'/callbacks', ['configuration_version' => 1, 'payload' => ['id' => 'unbound-event'], 'signature' => 'invalid'], $scope['headers'])->assertNotFound();
});

it('provisions an actor before credentials and rejects stale and foreign profile scopes', function (): void {
    $scope = runtimeTenantContext('gateway-service-actor-negative');
    $base = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($base, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])->assertCreated()->json('data.id');
    $initial = $this->postJson($base.'/'.$id.'/service-actors', ['configuration_version' => 1], $scope['headers'])->assertCreated();
    $actorId = $initial->json('data.service_actor_id');
    $this->getJson($base, $scope['headers'])->assertOk()->assertJsonPath('data.0.system_actor_id', $actorId)->assertJsonPath('data.0.credentials_configured', false)->assertJsonMissingPath('data.0.secret_reference');
    app(TenantContext::class)->initialize(tenantId: $scope['tenant_id'], institutionId: $scope['institution_id'], campusId: $scope['campus_id']);
    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    $worker = User::query()->create(['name' => 'Gateway worker seed', 'email' => Str::uuid7().'@example.test', 'password' => Str::random(64), 'status' => 'active']);
    TenantMembership::query()->create(['user_id' => $worker->getKey(), 'role_key' => 'finance_gateway_worker', 'permissions' => ['finance.gateway_events.ingest'], 'status' => 'active', 'accepted_at' => now()]);
    $this->postJson($base.'/'.$id.'/credentials', ['configuration_version' => 1, 'credential_token' => app(IssueGatewayCredentialToken::class)->handle($id, 'placeholder-merchant', Str::random(40))['token'], 'service_actor_id' => $worker->getKey()], $scope['headers'])->assertOk();
    $this->postJson($base.'/'.$id.'/service-actors', ['configuration_version' => 1], $scope['headers'])->assertConflict();
    $foreign = runtimeTenantContext('gateway-service-actor-foreign');
    $this->postJson($base.'/'.$id.'/service-actors', ['configuration_version' => 2], $foreign['headers'])->assertNotFound();
});

it('provisions credentials through the native actor-first flow without a seeded worker', function (): void {
    $scope = runtimeTenantContext('gateway-native-actor-first');
    $base = '/api/v1/finance/gateway-profiles';
    $id = $this->postJson($base, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $scope['headers'])->assertCreated()->json('data.id');
    $issued = $this->postJson($base.'/'.$id.'/service-actors', ['configuration_version' => 1], $scope['headers'])->assertCreated();
    $actorId = $issued->json('data.service_actor_id');
    $this->postJson($base.'/'.$id.'/credentials', [
        'configuration_version' => 1,
        'credential_token' => app(IssueGatewayCredentialToken::class)->handle($id, 'fixture-merchant', Str::random(40))['token'],
        'service_actor_id' => $actorId,
    ], $scope['headers'])->assertOk()->assertJsonPath('data.configuration_version', 2);
    $this->getJson($base, $scope['headers'])->assertOk()
        ->assertJsonPath('data.0.system_actor_id', $actorId)
        ->assertJsonPath('data.0.credentials_configured', true)
        ->assertJsonMissingPath('data.0.encrypted_credentials')
        ->assertJsonMissingPath('data.0.secret_reference');
});
