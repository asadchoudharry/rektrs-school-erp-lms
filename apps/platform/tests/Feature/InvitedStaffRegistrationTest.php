<?php

use App\Domain\Identity\Actions\CreateTenantInvitation;
use App\Domain\Identity\Models\TenantRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function staffRegistrationFixture(): array
{
    $context = runtimeTenantContext('staff-registration');
    $permissions = ['finance.fee-plans.publish'];
    TenantRole::query()->create([
        'role_key' => 'finance_admin',
        'name' => 'Finance administrator',
        'permissions' => $permissions,
        'is_privileged' => true,
        'is_system' => false,
        'status' => 'active',
        'version' => 1,
        'updated_by_hash' => str_repeat('a', 64),
    ]);
    $email = 'recipient@example.test';
    $result = app(CreateTenantInvitation::class)->handle($context['actor'], [
        'invitation_key' => (string) Str::uuid7(),
        'email' => $email,
        'role_key' => 'finance_admin',
        'permissions' => $permissions,
        'expires_at' => now()->addHour()->toIso8601String(),
    ]);
    $invitation = $result['invitation'];
    $proof = Crypt::encryptString(json_encode([
        'purpose' => 'staff-registration',
        'tenant' => $context['tenant_id'],
        'invitation' => $invitation->getKey(),
        'recipient' => hash('sha256', $email),
        'expires' => now()->addMinutes(15)->timestamp,
    ], JSON_THROW_ON_ERROR));

    return [$context, [
        'tenant_id' => $context['tenant_id'],
        'invitation_id' => $invitation->getKey(),
        'invitation_token' => $result['invitation_token'],
        'email' => $email,
        'name' => 'Finance Recipient',
        'password' => 'Cobalt!Harbor-8341',
        'email_proof' => $proof,
    ], $invitation];
}

it('F1-T01 creates a new verified identity with a restricted MFA membership', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)
        ->assertCreated()->assertJsonPath('data.status', 'pending_mfa');
    expect(User::query()->where('email', $input['email'])->firstOrFail()->email_verified_at)->not->toBeNull();
});

it('F1-T03/T06/T09/T16 rejects invalid registration proof and input without creating a user', function (string $field, mixed $value): void {
    [$context, $input] = staffRegistrationFixture();
    $input[$field] = $value;
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', 'recipient@example.test')->exists())->toBeFalse();
})->with([
    ['invitation_token', str_repeat('a', 64)],
    ['email', 'foreign@example.test'],
    ['email_proof', 'invalid'],
    ['password', 'weak'],
    ['role_key', 'tenant_owner'],
    ['permissions', ['*']],
]);

it('F1-T04/T05 rejects expired or revoked invitations', function (string $status): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $invitation->forceFill($status === 'expired'
        ? ['expires_at' => now()->subMinute()]
        : ['status' => 'revoked'])->save();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
})->with(['expired', 'revoked']);

it('F1-T13 refuses a second registration without duplicating identities', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertCreated();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->count())->toBe(1);
});

it('F1-S02 refuses authority that no longer matches the selected role', function (): void {
    [$context, $input] = staffRegistrationFixture();
    TenantRole::query()->where('role_key', 'finance_admin')->update(['status' => 'inactive']);
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
});

it('F1-S03 refuses to deliver recipient proof through the log mailer', function (): void {
    [$context, $input] = staffRegistrationFixture();
    config(['mail.default' => 'log']);
    $this->postJson('/api/v1/auth/staff-invitations/proof', $input)->assertStatus(503);
});

it('F1-T10 refuses to overwrite an existing account', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $user = User::query()->create([
        'name' => 'Existing Account',
        'email' => $input['email'],
        'password' => 'Violet!Orbit-5729',
        'email_verified_at' => now(),
    ]);
    $password = $user->password;
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect($user->fresh()->password)->toBe($password);
});

it('F1-S02 rejects changed permission snapshots even when the selected role remains active', function (): void {
    [$context, $input] = staffRegistrationFixture();
    TenantRole::query()->where('role_key', 'finance_admin')->firstOrFail()
        ->forceFill(['permissions' => ['finance.other']])->save();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
});

it('F1-S02 rejects malformed or empty permission lists', function (array $permissions): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $invitation->forceFill(['permissions' => $permissions])->save();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
})->with([
    [[]],
    [[123]],
    [['']],
    [['unexpected' => 'finance.fee-plans.publish']],
]);


it('F1-T17 rejects registration for a tenant that does not exist', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['tenant_id'] = (string) Str::uuid7();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertNotFound();
});

it('F1-T18 requires the tenant, invitation, token and recipient fields', function (string $field): void {
    [$context, $input] = staffRegistrationFixture();
    unset($input[$field]);
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
})->with(['tenant_id', 'invitation_id', 'invitation_token', 'email', 'name', 'password', 'email_proof']);

it('F1-T19 prohibits client-selected role, permissions and MFA authority', function (string $field, mixed $value): void {
    [$context, $input] = staffRegistrationFixture();
    $input[$field] = $value;
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
})->with([
    ['role_key', 'tenant_owner'],
    ['permissions', ['*']],
    ['mfa_required', false],
]);

it('F1-T20 rejects a privileged invitation when its MFA requirement is removed', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $invitation->forceFill(['mfa_required' => false])->save();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});

it('F1-T21 rejects an invitation whose tenant role is inactive', function (): void {
    [$context, $input] = staffRegistrationFixture();
    TenantRole::query()->where('role_key', 'finance_admin')->update(['status' => 'inactive']);
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});

it('F1-T22 rejects invitation authority after the inviter loses delegation permission', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $inviterMembership = $context['actor']->tenantMemberships()->firstOrFail();
    $inviterMembership->forceFill(['permissions' => ['sis.students.read']])->save();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});

it('F1-T23 rejects a privileged invitation created by an inviter with incomplete MFA', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $inviterMembership = $context['actor']->tenantMemberships()->firstOrFail();
    $inviterMembership->forceFill(['mfa_required_at' => now(), 'mfa_verified_at' => null])->save();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});

it('F1-T24 rejects an expired recipient verification proof', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['email_proof'] = Crypt::encryptString(json_encode([
        'purpose' => 'staff-registration',
        'tenant' => $context['tenant_id'],
        'invitation' => $input['invitation_id'],
        'recipient' => hash('sha256', $input['email']),
        'expires' => now()->subMinute()->timestamp,
    ], JSON_THROW_ON_ERROR));
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});

it('F1-T25 rejects recipient proof bound to a different tenant', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['email_proof'] = Crypt::encryptString(json_encode([
        'purpose' => 'staff-registration',
        'tenant' => (string) Str::uuid7(),
        'invitation' => $input['invitation_id'],
        'recipient' => hash('sha256', $input['email']),
        'expires' => now()->addMinutes(15)->timestamp,
    ], JSON_THROW_ON_ERROR));
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});

it('F1-T26 rejects registration without an independently verified recipient proof', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['email_proof'] = '';
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
});
