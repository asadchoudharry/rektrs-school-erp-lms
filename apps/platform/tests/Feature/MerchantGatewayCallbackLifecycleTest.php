<?php

use App\Domain\Finance\Actions\IssueGatewayCredentialToken;
use App\Domain\Finance\Contracts\MerchantGatewayAdapter;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Finance\Support\GatewayCredentialVault;
use App\Domain\Finance\Support\MerchantGatewayRegistry;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('accepts signed non-paid callbacks exactly once and rejects stale or rotated evidence', function (): void {
    $scope = runtimeTenantContext('gateway-callback-lifecycle');
    $base = '/api/v1/finance/gateway-profiles';
    $headers = $scope['headers'];
    $secret = Str::random(40);
    $replacement = Str::random(40);

    // This adapter exists only in the test container; production registry remains empty.
    $adapter = new class implements MerchantGatewayAdapter
    {
        public function verifyConfiguration(PaymentGatewayProfile $profile): bool
        {
            return is_array(app(GatewayCredentialVault::class)->resolve($profile));
        }

        public function verifyEvent(PaymentGatewayProfile $profile, array $payload, string $signature): ?array
        {
            $credentials = app(GatewayCredentialVault::class)->resolve($profile);
            if (! is_array($credentials) || ! hash_equals(
                hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), (string) $credentials['secret']),
                $signature,
            )) {
                return null;
            }

            return [
                'merchant_reference_hash' => hash('sha256', (string) $credentials['merchant']),
                'event_id' => $payload['id'],
                'event_type' => 'sandbox.event',
                'status' => $payload['status'],
            ];
        }
    };
    app()->instance(MerchantGatewayRegistry::class, new MerchantGatewayRegistry(['stripe' => $adapter]));

    $worker = User::query()->create([
        'name' => 'Synthetic worker',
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

    $id = $this->postJson($base, ['provider' => 'stripe', 'mode' => 'sandbox', 'allowed_currencies' => ['PKR']], $headers)
        ->assertCreated()->json('data.id');
    $profile = $base.'/'.$id;
    activateTestTenantContext($scope);
    $credentialToken = app(IssueGatewayCredentialToken::class)->handle($id, 'fixture-merchant', $secret)['token'];
    $this->postJson($profile.'/credentials', [
        'configuration_version' => 1,
        'credential_token' => $credentialToken,
        'service_actor_id' => $worker->getKey(),
    ], $headers)->assertOk()->assertJsonPath('data.configuration_version', 2)
        ->assertJsonMissingPath('data.encrypted_credentials')
        ->assertJsonMissingPath('data.secret_reference');
    activateTestTenantContext($scope);
    expect(PaymentGatewayProfile::query()->findOrFail($id)->getRawOriginal('encrypted_credentials'))->toBeNull();
    $issued = $this->postJson($profile.'/service-actors', ['configuration_version' => 2], $headers)->assertCreated();
    $serviceActor = User::query()->findOrFail($issued->json('data.service_actor_id'));
    $token = $issued->json('data.token');
    $this->postJson($profile.'/transitions', ['operation' => 'verify', 'configuration_version' => 2], $headers)->assertOk();
    $this->postJson($profile.'/transitions', ['operation' => 'enable', 'configuration_version' => 2], $headers)->assertOk();

    $payload = ['id' => 'fixture-event', 'status' => 'pending'];
    $sign = static fn (array $body, string $key): string => hash_hmac('sha256', json_encode($body, JSON_THROW_ON_ERROR), $key);
    $body = ['configuration_version' => 2, 'payload' => $payload, 'signature' => $sign($payload, $secret)];

    // Exercise persisted bearer authentication, not Sanctum's transient test token.
    $this->app['auth']->forgetGuards();
    $workerHeaders = [...$headers, 'Authorization' => 'Bearer '.$token];
    $event = $this->postJson($profile.'/callbacks', $body, $workerHeaders)->assertOk()
        ->assertJsonPath('meta.replayed', false)->json('data.id');
    $this->postJson($profile.'/callbacks', $body, $workerHeaders)->assertOk()
        ->assertJsonPath('meta.replayed', true)->assertJsonPath('data.id', $event);
    $this->postJson($profile.'/callbacks', [...$body, 'signature' => 'invalid'], $workerHeaders)->assertUnprocessable();
    $changed = [...$payload, 'status' => 'failed'];
    $this->postJson($profile.'/callbacks', [...$body, 'payload' => $changed, 'signature' => $sign($changed, $secret)], $workerHeaders)->assertUnprocessable();
    $paid = ['id' => 'fixture-paid', 'status' => 'paid'];
    $this->postJson($profile.'/callbacks', [...$body, 'payload' => $paid, 'signature' => $sign($paid, $secret)], $workerHeaders)->assertUnprocessable();

    app(PostgresTenantScope::class)->activate($scope['tenant_id']);
    expect(DB::table('payment_gateway_events')->where('provider_event_id', 'fixture-event')->count())->toBe(1)
        ->and(DB::table('payment_gateway_events')->where('provider_event_id', 'fixture-paid')->count())->toBe(0)
        ->and(DB::table('finance_outbox')->where('aggregate_id', $event)->count())->toBe(1);
    app(PostgresTenantScope::class)->clear();

    $this->app['auth']->forgetGuards();
    Sanctum::actingAs($scope['actor'], ['tenant:'.$scope['tenant_id'], 'tenant:access']);
    $this->postJson($profile.'/transitions', ['operation' => 'disable', 'configuration_version' => 2], $headers)->assertOk();
    activateTestTenantContext($scope);
    $replacementToken = app(IssueGatewayCredentialToken::class)->handle($id, 'fixture-merchant', $replacement)['token'];
    $this->postJson($profile.'/credentials', [
        'configuration_version' => 2,
        'credential_token' => $replacementToken,
        'service_actor_id' => $serviceActor->getKey(),
    ], $headers)->assertOk()->assertJsonPath('data.configuration_version', 3)->assertJsonPath('data.status', 'disabled')
        ->assertJsonMissingPath('data.encrypted_credentials')
        ->assertJsonMissingPath('data.secret_reference');
    $this->postJson($profile.'/transitions', ['operation' => 'verify', 'configuration_version' => 3], $headers)->assertOk();
    $this->postJson($profile.'/transitions', ['operation' => 'enable', 'configuration_version' => 3], $headers)->assertOk();

    $this->app['auth']->forgetGuards();
    $this->postJson($profile.'/callbacks', $body, $workerHeaders)->assertUnprocessable();
    $this->postJson($profile.'/callbacks', [...$body, 'configuration_version' => 3], $workerHeaders)->assertUnprocessable();
    $fresh = ['id' => 'fixture-after-rotation', 'status' => 'pending'];
    $this->postJson($profile.'/callbacks', [
        'configuration_version' => 3,
        'payload' => $fresh,
        'signature' => $sign($fresh, $replacement),
    ], $workerHeaders)->assertOk()->assertJsonPath('meta.replayed', false);
});
