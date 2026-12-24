<?php

use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Jobs\ProvisionSelfServiceSchool;
use App\Mail\SchoolOwnerClaimMail;
use App\Support\Tenancy\PostgresTenantScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('enrolls the first student and family as a self-service owner after MFA', function (): void {
    config([
        'onboarding.self_service' => true,
        'onboarding.claim_origin' => 'https://school.example.com',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.com',
        'mail.mailers.smtp.port' => 587,
        'mail.mailers.smtp.username' => null,
        'mail.mailers.smtp.password' => null,
        'mail.from.address' => 'noreply@school.example.org',
    ]);
    // A synthetic configuration exercises the production guard. Neither
    // the mail transport nor the queue sends anything outside this test.
    $this->seed(DatabaseSeeder::class);
    Queue::fake();
    Mail::fake();

    $recipient = 'day-one-owner@example.test';
    $response = $this->postJson('/api/v1/public/self-service-signup', [
        'school_name' => 'Day One Acceptance School',
        'campus_name' => 'Main Campus',
        'owner_email' => $recipient,
        'plan_code' => 'school-starter',
        'privacy_accepted' => true,
    ], ['Idempotency-Key' => 'day-one-acceptance-'.Str::uuid7()])->assertAccepted();
    $id = $response->json('data.id');
    Queue::assertPushed(ProvisionSelfServiceSchool::class, 1);
    Queue::assertPushed(ProvisionSelfServiceSchool::class, fn (ProvisionSelfServiceSchool $job): bool => $job->requestId === $id);
    $this->assertDatabaseCount('tenants', 0);
    Mail::assertNothingSent();

    $job = Queue::pushed(ProvisionSelfServiceSchool::class)->first();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    Mail::assertSent(SchoolOwnerClaimMail::class, 1);
    $mail = Mail::sent(SchoolOwnerClaimMail::class)->first();
    expect($mail->hasTo($recipient))->toBeTrue()
        ->and(parse_url($mail->claimUrl, PHP_URL_SCHEME))->toBe('https')
        ->and(parse_url($mail->claimUrl, PHP_URL_PATH))->toBe('/school-owner/onboarding');
    parse_str((string) parse_url($mail->claimUrl, PHP_URL_FRAGMENT), $claim);
    $tenantId = SelfServiceIntakeScope::run('request_id', $id, function () use ($id): string {
        $row = DB::table('self_service_onboarding_requests')->where('id', $id)->firstOrFail();
        expect($row->emailed_at)->not->toBeNull()
            ->and($row->claim_ciphertext)->toBeNull();

        return (string) $row->provisioned_tenant_id;
    });
    expect($claim['tenant_id'])->toBe($tenantId);
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'onboarding']);
    $password = 'Placeholder-Test-Only!123';
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', [
        ...$claim, 'email' => $recipient, 'name' => 'Synthetic Owner', 'password' => $password,
    ])->assertSuccessful();
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'onboarding']);
    $session = $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', [
        'tenant_id' => $tenantId, 'email' => $recipient, 'password' => $password,
    ])->assertCreated();
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', [
        'session' => ['code' => '2026-27', 'name' => 'Academic Year', 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31'],
        'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
        'classes' => [['code' => 'G1', 'name' => 'Grade One', 'sections' => [['code' => 'A', 'name' => 'Section A']]]],
    ], ['Authorization' => 'Bearer '.$session->json('data.token'), 'X-Onboarding-Tenant-ID' => $tenantId])
        ->assertCreated()->assertJsonPath('data.tenant_status', 'active');
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'active']);
    $this->assertDatabaseCount('tenants', 1);
    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        $this->assertDatabaseHas('tenant_onboarding_steps', ['tenant_id' => $tenantId, 'step_key' => 'launch_readiness', 'status' => 'completed']);
        $this->assertDatabaseHas('tenant_activation_requests', ['tenant_id' => $tenantId, 'status' => 'approved']);
        $this->assertDatabaseHas('tenant_onboarding_runs', ['tenant_id' => $tenantId, 'status' => 'activated']);
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('households', 0);
        $this->assertDatabaseCount('guardians', 0);
        $this->assertDatabaseCount('student_guardians', 0);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseHas('tenant_memberships', ['tenant_id' => $tenantId, 'role_key' => 'tenant_owner', 'status' => 'pending_mfa']);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
    // Each request must authenticate its own real bearer token, not a cached guard.
    Auth::forgetGuards();
    $credentials = ['email' => $recipient, 'password' => $password];
    $discovery = $this->postJson('/api/v1/auth/school-contexts', $credentials)
        ->assertOk()->assertJsonPath('data.attributes.contexts.0.membership.access_state', 'mfa_enrollment_required');
    $school = $discovery->json('data.attributes.contexts.0');
    expect($school['tenant']['id'])->toBe($tenantId);
    $institution = $school['institutions'][0];
    $campus = $institution['campuses'][0];
    $academicSession = $campus['academic_sessions'][0];
    $headers = [
        'X-Tenant-ID' => $tenantId,
        'X-Institution-ID' => $institution['id'],
        'X-Campus-ID' => $campus['id'],
        'X-Academic-Session-ID' => $academicSession['id'],
    ];
    $login = [...$credentials, 'tenant_id' => $tenantId, 'device_name' => 'day-one-owner'];
    $limited = $this->postJson('/api/v1/auth/tokens', $login)->assertCreated();
    expect($limited->json('data.attributes.abilities'))->toContain('identity:mfa:enroll')->not->toContain('tenant:access');
    $limitedHeaders = [...$headers, 'Authorization' => 'Bearer '.$limited->json('data.attributes.token')];
    Auth::forgetGuards();
    $this->getJson('/api/v1/sis/students', $limitedHeaders)->assertForbidden();
    Auth::forgetGuards();
    $mfa = $this->postJson('/api/v1/identity/mfa/enrollments', ['method' => 'totp'], $limitedHeaders)->assertCreated();
    parse_str((string) parse_url($mfa->json('meta.activation_payload'), PHP_URL_QUERY), $factor);
    expect($factor['secret'])->toBeString()->not->toBeEmpty();
    $code = app(TotpVerifier::class)->codeAt($factor['secret'], time());
    Auth::forgetGuards();
    $verified = $this->postJson('/api/v1/identity/mfa/enrollments/'.$mfa->json('data.id').'/verify', [
        'challenge_response' => $code,
    ], $limitedHeaders)->assertOk()->assertJsonPath('data.status', 'verified');
    expect($verified->json('meta.recovery_codes'))->toHaveCount(10);
    Auth::forgetGuards();
    $this->postJson('/api/v1/auth/tokens', $login)->assertUnprocessable();
    Auth::forgetGuards();
    $access = $this->postJson('/api/v1/auth/tokens', [...$login, 'mfa_code' => $code])->assertCreated();
    expect($access->json('data.attributes.abilities'))->toContain('tenant:access', 'role:tenant_owner')->not->toContain('identity:mfa:enroll');
    $headers['Authorization'] = 'Bearer '.$access->json('data.attributes.token');
    Auth::forgetGuards();
    $this->getJson('/api/v1/sis/students', $headers)->assertOk()->assertJsonPath('meta.total', 0);
    Auth::forgetGuards();
    $structure = $this->getJson('/api/v1/academics/structure', $headers)->assertOk()
        ->assertJsonPath('data.attributes.totals.active_enrollments', 0)->json('data.attributes');
    $section = $structure['programs'][0]['classes'][0]['sections'][0];
    $input = [
        'student_number_sequence_id' => $structure['number_sequences']['student'],
        'household_number_sequence_id' => $structure['number_sequences']['household'],
        'period_key' => $academicSession['code'],
        'given_name' => 'Synthetic Learner',
        'family_name' => 'Example',
        'date_of_birth' => '2018-04-18',
        'admitted_on' => $academicSession['starts_on'],
        'household_name' => 'Synthetic Example Family',
        'guardian_given_name' => 'Synthetic Guardian',
        'guardian_family_name' => 'Example',
        'guardian_email' => 'day-one-guardian@example.test',
        'guardian_relationship' => 'father',
        'academic_section_id' => $section['id'],
    ];
    $headers['Idempotency-Key'] = 'day-one-enrollment-'.Str::uuid7();
    Auth::forgetGuards();
    $student = $this->postJson('/api/v1/sis/students', $input, $headers)->assertCreated()
        ->assertJsonPath('data.attributes.student_number', 'STU-2026-27-00001')
        ->assertJsonPath('data.attributes.household.number', 'HH-2026-27-00001')
        ->assertJsonPath('data.attributes.guardians.0.email', 'day-one-guardian@example.test')
        ->assertJsonPath('data.attributes.active_enrollment.academic_section_id', $section['id']);
    $studentId = $student->json('data.id');
    Auth::forgetGuards();
    $this->postJson('/api/v1/sis/students', $input, $headers)->assertOk()->assertJsonPath('data.id', $studentId);
    Auth::forgetGuards();
    $this->getJson('/api/v1/sis/students/'.$studentId, $headers)->assertOk()
        ->assertJsonPath('data.attributes.household.name', 'Synthetic Example Family')
        ->assertJsonPath('data.attributes.guardians.0.relationship', 'father');
    Auth::forgetGuards();
    $this->getJson('/api/v1/sis/students', $headers)->assertOk()->assertJsonPath('meta.total', 1);
    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        foreach (['students', 'households', 'guardians', 'student_guardians', 'enrollments', 'sis_student_enrollment_receipts'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $ownerId = DB::table('tenant_memberships')->where('role_key', 'tenant_owner')->where('status', 'active')->value('user_id');
        expect($ownerId)->not->toBeNull();
        $receiptId = DB::table('sis_student_enrollment_receipts')
            ->where('tenant_id', $tenantId)->where('student_id', $studentId)->value('id');
        expect($receiptId)->not->toBeNull();
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenantId,
            'actor_id' => $ownerId,
            'action' => 'sis.student.enrolled',
            'aggregate_type' => 'sis_student_enrollment_receipt',
            'aggregate_id' => $receiptId,
            'after->student_id' => $studentId,
        ]);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});
