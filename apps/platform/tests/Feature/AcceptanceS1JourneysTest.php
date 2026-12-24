<?php

use App\Domain\Identity\Actions\CreateTenantInvitation;
use App\Domain\Identity\Models\TenantRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @return array{0:array<string,mixed>,1:array<string,mixed>} */
function a1StaffRegistrationFixture(): array
{
    $context = runtimeTenantContext('a1-staff-registration');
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
    $email = 'a1-recipient@example.test';
    $invitationResult = app(CreateTenantInvitation::class)->handle($context['actor'], [
        'invitation_key' => (string) Str::uuid7(),
        'email' => $email,
        'role_key' => 'finance_admin',
        'permissions' => $permissions,
        'expires_at' => now()->addHour()->toIso8601String(),
    ]);
    $invitation = $invitationResult['invitation'];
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
        'invitation_token' => $invitationResult['invitation_token'],
        'email' => $email,
        'name' => 'Finance Recipient',
        'password' => 'Cobalt!Harbor-8341',
        'email_proof' => $proof,
    ]];
}

it('A1 P13 creates a subject and offering through governed academic endpoints', function (): void {
    $context = runtimeTenantContext('a1-p13-create');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context, 'A1-MATH');

    $created = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated();

    activateTestTenantContext($context);
    expect(DB::table('subjects')->where('id', $subject)->count())->toBe(1)
        ->and(DB::table('subject_offerings')->where('id', $created->json('data.id'))->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'academics.subject_offering.created')
            ->where('aggregate_id', $created->json('data.id'))->count())->toBe(1);
});

it('A1 P13 returns governed 422 for an invalid offering without partial creation', function (): void {
    $context = runtimeTenantContext('a1-p13-invalid');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context, 'A1-SCI');
    $payload = f2OfferingPayload($context, $session, $subject);
    $payload['academic_section_id'] = (string) Str::uuid7();

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['academic_section_id']);

    activateTestTenantContext($context);
    expect(DB::table('subject_offerings')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'academics.subject_offering.created')->count())->toBe(0);
});

it('A1 P14 registers an invited staff identity and pending-MFA membership', function (): void {
    [$context, $input] = a1StaffRegistrationFixture();

    $this->postJson('/api/v1/auth/staff-invitations/register', $input)
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_mfa');

    $user = User::query()->where('email', $input['email'])->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull();

    activateTestTenantContext($context);
    $membership = DB::table('tenant_memberships')
        ->where('tenant_id', $context['tenant_id'])
        ->where('user_id', $user->getKey())
        ->first();
    expect($membership)->not->toBeNull()
        ->and($membership->role_key)->toBe('finance_admin')
        ->and($membership->status)->toBe('pending_mfa');
});

it('A1 P17 creates an exam from a valid offering and rejects invalid offering with 422 and no partial rows', function (): void {
    $context = runtimeTenantContext('a1-p17-invalid-offering');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context, 'A1-ENG');
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated()->json('data.id');

    $payload = [
        'name' => 'A1 Term Examination',
        'code' => 'A1-TERM-1',
        'exam_type' => 'term',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'assessments' => [[
            'academic_section_id' => $context['section_id'],
            'subject_offering_id' => $offering,
            'title' => 'English',
            'maximum_marks' => '100',
            'pass_marks' => '40',
        ]],
    ];

    $this->postJson('/api/v1/academic-operations/exams', $payload, [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
    ])->assertCreated();

    $invalid = $payload;
    $invalid['code'] = 'A1-TERM-2';
    $invalid['assessments'][0]['subject_offering_id'] = (string) Str::uuid7();

    $response = $this->postJson('/api/v1/academic-operations/exams', $invalid, [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
    ]);
    $response->assertUnprocessable()->assertJsonValidationErrors(['assessments.0.subject_offering_id']);
    expect($response->status())->not->toBe(500);

    activateTestTenantContext($context);
    expect(DB::table('exams')->where('code', 'A1-TERM-1')->count())->toBe(1)
        ->and(DB::table('exams')->where('code', 'A1-TERM-2')->count())->toBe(0)
        ->and(DB::table('exam_assessments')->count())->toBe(1);
});
