<?php

use App\Domain\Communication\Actions\ManageCommunicationMessageTemplates;
use App\Domain\Communication\Actions\ScheduleCommunicationCampaign;
use App\Domain\Finance\Models\PaymentGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('creates encrypted SMS templates and requires a different checker to publish', function (): void {
    $scope = runtimeTenantContext('template-lifecycle');
    $url = '/api/v1/communications/templates';
    $action = app(ManageCommunicationMessageTemplates::class);
    $template = $action->create($scope['actor'], ['template_key' => 'fee-reminder', 'channel' => 'sms', 'body' => 'Your school fee is due.']);
    expect($template->status)->toBe('draft')->and($template->content_checksum)->toBe(hash('sha256', 'Your school fee is due.'))
        ->and($template->toArray())->not->toHaveKey('body_encrypted');

    $checker = User::query()->create(['name' => 'Template Checker', 'email' => 'template-checker@example.test', 'password' => 'not-used-in-test', 'email_verified_at' => now(), 'status' => 'active']);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $scope['tenant_id'], 'user_id' => $checker->getKey(),
        'role_key' => 'institution_owner', 'permissions' => json_encode(['communications.templates.publish'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => $action->publish($scope['actor'], $template))->toThrow(ValidationException::class);
    Sanctum::actingAs($checker, ["tenant:{$scope['tenant_id']}", 'tenant:access']);
    $this->getJson($url, $scope['headers'])->assertOk()->assertJsonCount(1, 'data');
    activateTestTenantContext($scope);
    $published = $action->publish($checker, $template);
    expect($published->status)->toBe('published')->and($published->published_by)->toBe($checker->getKey());
});

it("updates only the original author's draft", function (): void {
    $scope = runtimeTenantContext('template-update');
    $action = app(ManageCommunicationMessageTemplates::class);
    $template = $action->create($scope['actor'], ['template_key' => 'announcement', 'channel' => 'sms', 'body' => 'First version']);
    $updated = $action->update($scope['actor'], $template, ['body' => 'Updated version']);
    expect($updated->version)->toBe(2)->and($updated->content_checksum)->toBe(hash('sha256', 'Updated version'));
});

it('provisions Sendqon credentials through the governed P2 credential store and leaves sandbox disabled', function (): void {
    $scope = runtimeTenantContext('sendqon-sandbox-provision');
    $worker = User::query()->create(['name' => 'Dedicated Gateway Worker', 'email' => 'gateway-worker@example.test', 'password' => 'not-used-in-test', 'email_verified_at' => now(), 'status' => 'active']);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $scope['tenant_id'], 'user_id' => $worker->getKey(),
        'role_key' => 'finance_gateway_worker', 'permissions' => json_encode(['finance.gateway_events.ingest'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->getJson('/api/v1/communications/providers/sendqon/sandbox', $scope['headers'])
        ->assertOk()->assertJsonPath('data.service_actors.0.id', $worker->getKey());
    $this->putJson('/api/v1/communications/providers/sendqon/sandbox', [
        'api_token' => 'synthetic-sendqon-token-value', 'merchant_reference' => 'synthetic-tenant-workspace',
        'service_actor_id' => $worker->getKey(),
    ], $scope['headers'])->assertCreated()->assertJsonPath('data.mode', 'sandbox')->assertJsonPath('data.status', 'disabled')
        ->assertJsonPath('data.has_credentials', true)->assertJsonMissingPath('data.secret_reference');
    activateTestTenantContext($scope);
    $profile = PaymentGatewayProfile::query()->where('provider', 'sendqon')->firstOrFail();
    $firstReference = $profile->secret_reference;
    $credential = PaymentGatewayCredentialToken::query()->findOrFail($firstReference);
    $storedCiphertext = DB::table('payment_gateway_credential_tokens')->where('id', $firstReference)->value('encrypted_payload');
    expect($profile->mode)->toBe('sandbox')->and($profile->status)->toBe('disabled')
        ->and($profile->getAttribute('encrypted_credentials'))->toBeNull()
        ->and($profile->decryptedCredentials())->toBe(['merchant' => 'synthetic-tenant-workspace', 'secret' => 'synthetic-sendqon-token-value'])
        ->and($credential->status)->toBe('consumed')
        ->and($storedCiphertext)->not->toContain('synthetic-sendqon-token-value');

    // A rejected replacement must leave the current active configuration
    // and its consumed reference intact, without orphaning an issued token.
    $profile->forceFill(['status' => 'active', 'verified_at' => now()])->save();
    $this->putJson('/api/v1/communications/providers/sendqon/sandbox', [
        'api_token' => 'synthetic-sendqon-token-value', 'merchant_reference' => 'synthetic-tenant-workspace',
        'service_actor_id' => $worker->getKey(),
    ], $scope['headers'])->assertUnprocessable();
    activateTestTenantContext($scope);
    $profile->refresh();
    expect($profile->status)->toBe('active')->and($profile->secret_reference)->toBe($firstReference)
        ->and(PaymentGatewayCredentialToken::query()->where('payment_gateway_profile_id', $profile->getKey())->count())->toBe(1);

    $this->putJson('/api/v1/communications/providers/sendqon/sandbox', [
        'api_token' => 'synthetic-sendqon-rotated-value', 'merchant_reference' => 'synthetic-tenant-workspace',
        'service_actor_id' => $worker->getKey(),
    ], $scope['headers'])->assertCreated()->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.has_credentials', true)
        ->assertJsonPath('data.configuration_version', 3);
    activateTestTenantContext($scope);
    $profile->refresh();
    expect($profile->secret_reference)->not->toBe($firstReference)
        ->and($profile->verified_at)->toBeNull()
        ->and($credential->fresh()->status)->toBe('revoked')
        ->and($profile->decryptedCredentials())->toBe(['merchant' => 'synthetic-tenant-workspace', 'secret' => 'synthetic-sendqon-rotated-value']);
    $this->getJson('/api/v1/communications/providers/sendqon/sandbox', $scope['headers'])
        ->assertOk()->assertJsonPath('data.profile.has_credentials', true)->assertJsonMissingPath('data.profile.secret_reference');
});

it('does not expose another tenant templates or Sendqon profile', function (): void {
    $a = runtimeTenantContext('template-tenant-a');
    app(ManageCommunicationMessageTemplates::class)->create($a['actor'], ['template_key' => 'tenant-a-only', 'channel' => 'sms', 'body' => 'Private notice']);
    $b = runtimeTenantContext('template-tenant-b');
    $this->getJson('/api/v1/communications/templates', $b['headers'])->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/communications/providers/sendqon/sandbox', $b['headers'])->assertOk()->assertJsonPath('data.profile', null);
});

it('requires a published SMS template and matching checksum for SMS campaign creation', function (): void {
    $scope = runtimeTenantContext('template-campaign');
    $action = app(ManageCommunicationMessageTemplates::class);
    $template = $action->create($scope['actor'], ['template_key' => 'school-alert', 'channel' => 'sms', 'body' => 'School closes at noon.']);
    $checker = User::query()->create(['name' => 'Campaign Checker', 'email' => 'campaign-checker@example.test', 'password' => 'not-used-in-test', 'email_verified_at' => now(), 'status' => 'active']);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $scope['tenant_id'], 'user_id' => $checker->getKey(),
        'role_key' => 'institution_owner', 'permissions' => json_encode(['communications.templates.publish'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $published = $action->publish($checker, $template);
    $input = [
        'name' => 'School alert', 'kind' => 'announcement', 'template_key' => $published->template_key,
        'content_checksum' => $published->content_checksum, 'channels' => ['sms'], 'consent_basis' => 'contract',
        'timezone' => 'Asia/Karachi', 'scheduled_for' => now()->addHour()->toIso8601String(),
    ];
    expect(app(ScheduleCommunicationCampaign::class)->create($scope['actor'], $input)->status)->toBe('draft');
    expect(fn () => app(ScheduleCommunicationCampaign::class)->create($scope['actor'], [...$input, 'content_checksum' => str_repeat('a', 64)]))
        ->toThrow(ValidationException::class);
});

it('lists only dedicated gateway workers from the active tenant', function (): void {
    $tenantA = runtimeTenantContext('gateway-worker-tenant-a');
    $workerA = User::query()->create([
        'name' => 'Tenant A Gateway Worker',
        'email' => 'gateway-worker-a@example.test',
        'password' => 'not-used-in-test',
        'email_verified_at' => now(),
        'status' => 'active',
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantA['tenant_id'],
        'user_id' => $workerA->getKey(),
        'role_key' => 'finance_gateway_worker',
        'permissions' => json_encode(['finance.gateway_events.ingest'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $tenantB = runtimeTenantContext('gateway-worker-tenant-b');
    $workerB = User::query()->create([
        'name' => 'Tenant B Gateway Worker',
        'email' => 'gateway-worker-b@example.test',
        'password' => 'not-used-in-test',
        'email_verified_at' => now(),
        'status' => 'active',
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantB['tenant_id'],
        'user_id' => $workerB->getKey(),
        'role_key' => 'finance_gateway_worker',
        'permissions' => json_encode(['finance.gateway_events.ingest'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/v1/communications/providers/sendqon/sandbox', $tenantB['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data.service_actors')
        ->assertJsonPath('data.service_actors.0.id', $workerB->getKey())
        ->assertJsonMissing(['id' => $workerA->getKey()]);
});

it('exposes server-owned template actions and persists an authorized draft edit over HTTP', function (): void {
    $scope = runtimeTenantContext('template-http-edit');
    $url = '/api/v1/communications/templates';
    $created = $this->postJson($url, [
        'template_key' => 'edit-notice',
        'channel' => 'sms',
        'body' => 'Initial notice',
    ], $scope['headers'])->assertCreated()
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.can_publish', false);
    $id = $created->json('data.id');

    $this->putJson($url.'/'.$id, ['body' => 'Revised notice'], $scope['headers'])
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.body', 'Revised notice')
        ->assertJsonPath('data.content_checksum', hash('sha256', 'Revised notice'));

    $foreign = runtimeTenantContext('template-http-edit-foreign');
    $this->putJson($url.'/'.$id, ['body' => 'Foreign edit'], $foreign['headers'])->assertNotFound();
});
