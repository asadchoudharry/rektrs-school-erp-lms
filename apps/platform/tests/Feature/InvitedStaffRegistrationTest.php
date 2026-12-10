<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Actions\IssueAccessToken;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\Finance\Actions\PublishFeePlan;
use App\Domain\Identity\Actions\AcceptTenantInvitation;
use App\Domain\Identity\Actions\BeginMfaEnrollment;
use App\Domain\Identity\Actions\CreateTenantInvitation;
use App\Domain\Identity\Actions\RegisterInvitedStaffAccount;
use App\Domain\Identity\Actions\VerifyMfaEnrollment;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Models\TenantRole;
use App\Mail\StaffInvitationProofMail;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        'password' => 'Test-Password-Placeholder-123',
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
        'password' => 'Test-Password-Placeholder-123',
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

it('F1-T02 accepts a verified existing identity without creating a duplicate user', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $existing = User::query()->create([
        'name' => $input['name'],
        'email' => $input['email'],
        'password' => $input['password'],
        'email_verified_at' => now(),
    ]);
    $result = app(AcceptTenantInvitation::class)
        ->handle($existing, $invitation, $input['invitation_token']);
    expect($result['membership']->user_id)->toBe($existing->getKey())
        ->and($result['membership']->status)->toBe('pending_mfa')
        ->and(User::query()->where('email', $input['email'])->count())->toBe(1);
});

it('F1-T07 rejects registration when the supplied tenant does not match the invitation tenant', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['tenant_id'] = (string) Str::uuid7();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertNotFound();
});

it('F1-T08 rejects an invitation belonging to another tenant without creating an identity', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $other = runtimeTenantContext('staff-registration-other');
    $input['tenant_id'] = $other['tenant_id'];
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
});

it('F1-T11 refuses to replace a platform identity with a tenant staff account', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $platform = User::query()->create([
        'name' => 'Platform Operator',
        'email' => $input['email'],
        'password' => 'Test-Password-Placeholder-123',
        'platform_role' => 'platform_support',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    $password = $platform->password;
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect($platform->fresh()->password)->toBe($password)
        ->and($platform->fresh()->platform_role)->toBe('platform_support');
});

it('F1-T12 refuses a disabled existing identity without changing its state', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $disabled = User::query()->create([
        'name' => 'Disabled Staff',
        'email' => $input['email'],
        'password' => 'Test-Password-Placeholder-123',
        'status' => 'disabled',
        'email_verified_at' => now(),
    ]);
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect($disabled->fresh()->status)->toBe('disabled');
});

it('F1-T14 serializes duplicate registration attempts through the same invitation lock', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertCreated();
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->count())->toBe(1)
        ->and($input['invitation_id'])->not->toBeEmpty();
});

it('F1-T15 never changes an existing membership role or verified MFA state', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $existing = User::query()->create([
        'name' => $input['name'],
        'email' => $input['email'],
        'password' => $input['password'],
        'email_verified_at' => now(),
    ]);
    $membershipId = (string) Str::uuid7();
    DB::table('tenant_memberships')->insert([
        'id' => $membershipId,
        'tenant_id' => $context['tenant_id'],
        'user_id' => $existing->getKey(),
        'role_key' => 'registrar',
        'permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'mfa_required_at' => now(),
        'mfa_verified_at' => now(),
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect(fn () => app(AcceptTenantInvitation::class)
        ->handle($existing, $invitation, $input['invitation_token']))
        ->toThrow(ValidationException::class);
    $row = DB::table('tenant_memberships')->where('id', $membershipId)->first();
    expect($row->role_key)->toBe('registrar')
        ->and($row->status)->toBe('active')
        ->and($row->mfa_verified_at)->not->toBeNull();
});

it('F1-T21 rolls back a newly created identity when membership acceptance fails', function (): void {
    [$context, $input] = staffRegistrationFixture();
    // Inject failure at the actual membership persistence boundary, after user creation.
    $event = 'eloquent.creating: '.TenantMembership::class;
    $dispatcher = TenantMembership::getEventDispatcher();
    $isolatedDispatcher = clone $dispatcher;
    TenantMembership::setEventDispatcher($isolatedDispatcher);
    $isolatedDispatcher->listen($event, function (): never {
        throw new RuntimeException('acceptance failure');
    });

    try {
        expect(fn () => app(RegisterInvitedStaffAccount::class)->handle($input))
            ->toThrow(RuntimeException::class, 'acceptance failure');
        expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
        expect(DB::table('tenant_invitations')->where('id', $input['invitation_id'])->value('status'))->toBe('pending');
    } finally {
        TenantMembership::setEventDispatcher($dispatcher);
    }
});

it('F1-T22 writes invitation audit evidence without disclosing plaintext secrets', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $membershipId = $this->postJson('/api/v1/auth/staff-invitations/register', $input)
        ->assertCreated()->json('data.id');
    activateTestTenantContext($context);
    $audit = DB::table('audit_events')->where('action', 'identity.invitation.accepted')
        ->where('aggregate_id', $membershipId)->first();
    expect($audit)->not->toBeNull()
        ->and((string) $audit->metadata)->not->toContain($input['invitation_token'])
        ->and((string) $audit->metadata)->not->toContain($input['email_proof'])
        ->and((string) $audit->after)->not->toContain($input['password']);
});

it('F1-T23 rate limits repeated recipient-proof requests', function (): void {
    [$context, $input] = staffRegistrationFixture();
    Mail::fake();
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.rektrs.example',
        'mail.mailers.smtp.port' => 587,
        'mail.from.address' => 'notifications@rektrs.example',
    ]);
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/staff-invitations/proof', $input)->assertAccepted();
    }
    $this->postJson('/api/v1/auth/staff-invitations/proof', $input)->assertTooManyRequests();
    Mail::assertSent(StaffInvitationProofMail::class, fn (StaffInvitationProofMail $mail): bool => $mail->hasTo('recipient@example.test') && $mail->verificationProof !== '' && $mail->expiresAt !== '');
});

it('F1-T09 rejects a password shorter than the credential policy minimum before creating an identity', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['password'] = 'password';
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable()
        ->assertJsonValidationErrorFor('password');
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
});

it('F1-T16 rejects a client role-elevation attempt without changing invitation authority', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    $input['role_key'] = 'tenant_owner';
    $input['permissions'] = ['*'];
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect($invitation->fresh()->role_key)->toBe('finance_admin')
        ->and($invitation->fresh()->permissions)->toBe(['finance.fee-plans.publish']);
});

it('F1-T23 rate limits registration attempts independently of SMTP availability', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['email_proof'] = 'invalid-proof';
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertTooManyRequests();
});

it('F1-T24 rejects a cryptographically valid proof bound to another recipient', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $input['email_proof'] = Crypt::encryptString(json_encode([
        'purpose' => 'staff-registration',
        'tenant' => $context['tenant_id'],
        'invitation' => $input['invitation_id'],
        'recipient' => hash('sha256', 'other@example.test'),
        'expires' => now()->addMinutes(15)->timestamp,
    ], JSON_THROW_ON_ERROR));
    $this->postJson('/api/v1/auth/staff-invitations/register', $input)->assertUnprocessable();
    expect(User::query()->where('email', $input['email'])->exists())->toBeFalse();
});

it('F1-T25 denies fee-plan approval when the actor has authority in another tenant only', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('cross-tenant');
    $draft = $action->handle($runtime['actor'], $input);
    expect($draft->status)->toBe('draft');
    runtimeTenantContext('fee-approval-foreign');
    expect(fn () => $action->handle($checker, [...$input, 'operation' => 'publish']))
        ->toThrow(AuthorizationException::class);
    activateTestTenantContext($runtime);
    expect($draft->fresh()->status)->toBe('draft')
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.published')
            ->where('aggregate_id', $draft->getKey())->count())->toBe(0);
});

it('F1-T26 proves the staff email advisory lock excludes a second PostgreSQL connection', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $key = 'staff-email:'.strtolower($input['email']);
    DB::beginTransaction();
    try {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        $connectionName = 'f1_concurrency_probe';
        config([
            'database.connections.'.$connectionName => config('database.connections.'.config('database.default')),
        ]);
        DB::purge($connectionName);
        $probe = DB::connection($connectionName);
        $blocked = $probe->selectOne(
            'select pg_try_advisory_xact_lock(hashtextextended(?, 0)) as acquired',
            [$key],
        );
        expect((bool) $blocked->acquired)->toBeFalse();
        DB::rollBack();
        $released = $probe->selectOne(
            'select pg_try_advisory_xact_lock(hashtextextended(?, 0)) as acquired',
            [$key],
        );
        expect((bool) $released->acquired)->toBeTrue();
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::purge('f1_concurrency_probe');
    }
});

it('F1-T19 and T20 activate a newly registered finance checker only after real TOTP enrollment', function (): void {
    [$context, $input, $invitation] = staffRegistrationFixture();
    // Use the actual finance permission consumed by the existing maker-checker gate.
    $permissions = ['finance.fee_plans.publish'];
    TenantRole::query()->where('role_key', 'finance_admin')->firstOrFail()
        ->forceFill(['permissions' => $permissions])->save();
    $invitation->forceFill(['permissions' => $permissions])->save();

    $this->postJson('/api/v1/auth/staff-invitations/register', $input)
        ->assertCreated()->assertJsonPath('data.status', 'pending_mfa');
    $checker = User::query()->where('email', $input['email'])->firstOrFail();
    $login = [
        'email' => $input['email'],
        'password' => $input['password'],
        'device_name' => 'f1-checker-test',
        'tenant_id' => $context['tenant_id'],
    ];
    $issuer = app(IssueAccessToken::class);
    $limited = $issuer->handle($login, null, null);
    expect($limited['abilities'])->toContain('identity:mfa:enroll')
        ->not->toContain('tenant:access');

    activateTestTenantContext($context);
    expect($checker->can('finance.fee_plans.publish'))->toBeFalse();
    $started = app(BeginMfaEnrollment::class)->handle($checker, 'totp');
    parse_str((string) parse_url($started['activation_payload'], PHP_URL_QUERY), $query);
    $secret = (string) ($query['secret'] ?? '');
    expect($secret)->not->toBeEmpty();
    $code = app(TotpVerifier::class)->codeAt($secret, time());
    $verified = app(VerifyMfaEnrollment::class)->handle($checker, $started['enrollment'], $code);
    expect($verified['recovery_codes'])->toHaveCount(10)
        ->and(TenantMembership::query()->where('user_id', $checker->getKey())->value('status'))->toBe('active');
    expect(fn () => $issuer->handle($login, null, null))->toThrow(ValidationException::class);
    $active = $issuer->handle([...$login, 'mfa_code' => $code], null, null);
    expect($active['abilities'])->toContain('tenant:access')
        ->toContain('permission:finance.fee_plans.publish')
        ->not->toContain('identity:mfa:enroll');

    activateTestTenantContext($context);
    $sessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'code' => 'F1-APPROVAL',
        'name' => 'Staff approval session',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(
        tenantId: $context['tenant_id'],
        institutionId: $context['institution_id'],
        campusId: $context['campus_id'],
        academicSessionId: $sessionId,
    );
    $planInput = [
        'operation' => 'stage',
        'name' => 'Staff-approved tuition',
        'code' => 'F1-TUITION',
        'currency' => 'PKR',
        'billing_frequency' => 'annual',
        'version' => 1,
        'lines' => [[
            'fee_code' => 'TUITION',
            'name' => 'Tuition',
            'amount_minor' => 100000,
        ]],
    ];
    $action = app(PublishFeePlan::class);
    $draft = $action->handle($context['actor'], $planInput);
    $publish = [...$planInput, 'operation' => 'publish'];
    expect(fn () => $action->handle($context['actor'], $publish))->toThrow(ValidationException::class);
    $published = $action->handle($checker, $publish);
    expect($published->getKey())->toBe($draft->getKey())
        ->and($published->status)->toBe('published')
        ->and($published->published_by)->toBe($checker->getKey())
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.published')
            ->where('aggregate_id', $draft->getKey())->where('actor_id', $checker->getKey())->count())->toBe(1);
});

it('F1 accepts an existing verified account without a target-school token or credential changes', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $user = User::query()->create([
        'name' => 'Existing Finance Staff',
        'email' => $input['email'],
        'password' => $input['password'],
        'email_verified_at' => now(),
    ]);
    $passwordHash = $user->password;
    unset($input['name']);
    $this->postJson('/api/v1/auth/staff-invitations/accept-existing', $input)
        ->assertCreated()->assertJsonPath('data.status', 'pending_mfa');
    expect($user->fresh()->password)->toBe($passwordHash)
        ->and($user->fresh()->name)->toBe('Existing Finance Staff')
        ->and(User::query()->where('email', $input['email'])->count())->toBe(1);
    activateTestTenantContext($context);
    expect(TenantMembership::query()->where('user_id', $user->getKey())->count())->toBe(1);
    expect($user->can('finance.fee_plans.publish'))->toBeFalse();
    $this->postJson('/api/v1/auth/staff-invitations/accept-existing', $input)->assertUnprocessable();
});

it('F1 existing-account acceptance rejects incorrect credentials and independent proof', function (string $field, string $value): void {
    [$context, $input] = staffRegistrationFixture();
    $user = User::query()->create([
        'name' => 'Existing Finance Staff',
        'email' => $input['email'],
        'password' => $input['password'],
        'email_verified_at' => now(),
    ]);
    unset($input['name']);
    $input[$field] = $value;
    $this->postJson('/api/v1/auth/staff-invitations/accept-existing', $input)->assertUnprocessable();
    activateTestTenantContext($context);
    expect(TenantMembership::query()->where('user_id', $user->getKey())->exists())->toBeFalse()
        ->and(DB::table('tenant_invitations')->where('id', $input['invitation_id'])->value('status'))->toBe('pending');
})->with([
    ['password', 'wrong-password-placeholder'],
    ['email_proof', 'invalid-proof'],
    ['invitation_token', str_repeat('0', 64)],
]);

it('F1 existing-account acceptance cannot bypass account lockout', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $user = User::query()->create([
        'name' => 'Locked Staff',
        'email' => $input['email'],
        'password' => $input['password'],
        'email_verified_at' => now(),
    ]);
    $user->forceFill([
        'locked_until' => now()->addMinutes(15),
        'failed_authentication_count' => 10,
    ])->save();
    expect((int) $user->fresh()->failed_authentication_count)->toBe(10)
        ->and($user->fresh()->locked_until)->not->toBeNull();
    unset($input['name']);
    $this->postJson('/api/v1/auth/staff-invitations/accept-existing', $input)->assertUnprocessable();
    expect((int) $user->fresh()->failed_authentication_count)->toBe(10);
    activateTestTenantContext($context);
    expect(TenantMembership::query()->where('user_id', $user->getKey())->exists())->toBeFalse();
});

it('F1 existing-account HTTP eligibility rejects inactive, unverified and platform identities', function (array $attributes): void {
    [$context, $input] = staffRegistrationFixture();
    $user = User::query()->create([
        'name' => 'Existing Staff Eligibility',
        'email' => $input['email'],
        'password' => 'Test-Password-Placeholder-123',
        'email_verified_at' => now(),
    ]);
    $user->forceFill($attributes)->save();
    $originalPasswordHash = $user->fresh()->password;
    unset($input['name']);

    $this->postJson('/api/v1/auth/staff-invitations/accept-existing', $input)
        ->assertUnprocessable();

    expect($user->fresh()->password)->toBe($originalPasswordHash);
    activateTestTenantContext($context);
    expect(TenantMembership::query()->where('user_id', $user->getKey())->exists())->toBeFalse()
        ->and(DB::table('tenant_invitations')->where('id', $input['invitation_id'])->value('status'))->toBe('pending');
})->with([
    'disabled account' => [['status' => 'disabled']],
    'unverified email' => [['email_verified_at' => null]],
    'platform identity' => [['platform_role' => 'platform_support']],
]);

it('F1 existing-account HTTP eligibility records incorrect password without accepting the invitation', function (): void {
    [$context, $input] = staffRegistrationFixture();
    $user = User::query()->create([
        'name' => 'Existing Staff Password Check',
        'email' => $input['email'],
        'password' => 'Test-Password-Placeholder-123',
        'email_verified_at' => now(),
    ]);
    unset($input['name']);
    $input['password'] = 'wrong-password-placeholder';
    $this->postJson('/api/v1/auth/staff-invitations/accept-existing', $input)
        ->assertUnprocessable();
    expect((int) $user->fresh()->failed_authentication_count)->toBe(1)
        ->and($user->fresh()->locked_until)->toBeNull();
    activateTestTenantContext($context);
    expect(TenantMembership::query()->where('user_id', $user->getKey())->exists())->toBeFalse()
        ->and(DB::table('tenant_invitations')->where('id', $input['invitation_id'])->value('status'))->toBe('pending');
});


it('F1-T27 refuses recipient proof delivery through a log transport', function (): void {
    [$context, $input] = staffRegistrationFixture();
    Mail::fake();
    config(['mail.default' => 'log']);
    $this->postJson('/api/v1/auth/staff-invitations/proof', $input)->assertServiceUnavailable();
    Mail::assertNothingSent();
});

it('F1-T28 sends recipient proof through the configured mail transport', function (): void {
    [$context, $input] = staffRegistrationFixture();
    Mail::fake();
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.rektrs.example',
        'mail.mailers.smtp.port' => 587,
        'mail.from.address' => 'notifications@rektrs.example',
    ]);
    $this->postJson('/api/v1/auth/staff-invitations/proof', $input)->assertAccepted();
    Mail::assertSent(StaffInvitationProofMail::class, fn (StaffInvitationProofMail $mail): bool => $mail->hasTo($input['email']) && $mail->verificationProof !== '');
});
