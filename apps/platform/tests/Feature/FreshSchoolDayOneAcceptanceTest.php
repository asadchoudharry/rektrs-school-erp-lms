<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\Documents\DigitalIdPdfRenderer;
use App\Domain\Documents\GovernedDocumentOperations;
use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Jobs\Documents\RenderDigitalId;
use App\Jobs\ProvisionSelfServiceSchool;
use App\Mail\SchoolOwnerClaimMail;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('enrolls the first student and family as a self-service owner after MFA and accepts fresh school Digital ID journeys', function (): void {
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
        foreach (['employees', 'student_digital_id_cards', 'staff_digital_id_cards', 'legacy_record_links', 'tenant_import_plans', 'tenant_import_batches'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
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
    foreach (['/api/v1/sis/digital-id-cards', '/api/v1/operations/staff-digital-id-cards'] as $path) {
        Auth::forgetGuards();
        $this->getJson($path, $limitedHeaders)->assertForbidden();
    }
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
    foreach (['/api/v1/sis/digital-id-cards', '/api/v1/operations/staff-digital-id-cards'] as $path) {
        Auth::forgetGuards();
        $this->getJson($path, $headers)->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'data');
    }
    Auth::forgetGuards();
    $this->getJson('/api/v1/operations/people', $headers)->assertOk()->assertJsonCount(0, 'data.attributes.employees');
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

    // Continue the same genuine self-service tenant, not runtimeTenantContext
    // or a legacy import fixture. All person records are newly registered.
    $this->withoutVite();
    Storage::fake('local');
    Auth::forgetGuards();
    $employee = $this->postJson('/api/v1/operations/employees', [
        'employee_number' => 'M4-EMP-00001',
        'display_name' => 'Synthetic Staff',
        'department_code' => 'ACADEMIC',
        'designation_code' => 'TEACHER',
        'employment_type' => 'permanent',
        'joined_on' => now()->toDateString(),
        'event_key' => 'fresh-m4-employee-'.Str::uuid7(),
        'evidence_checksum' => hash('sha256', 'synthetic employee registration'),
    ], $headers)->assertCreated()->assertJsonPath('data.status', 'onboarding');
    $employeeId = (string) $employee->json('data.id');
    Auth::forgetGuards();
    $this->postJson('/api/v1/operations/employees/'.$employeeId.'/transitions', [
        'event_key' => 'fresh-m4-activate-'.Str::uuid7(),
        'to_status' => 'active',
        'reason_code' => 'synthetic_activation',
        'evidence_checksum' => hash('sha256', 'synthetic employee activation'),
        'occurred_at' => now()->toIso8601String(),
    ], $headers)->assertOk()->assertJsonPath('data.status', 'active');

    // Use the genuine governed document actions and separate synthetic
    // platform maker/checker. No direct approval or artifact rows are inserted.
    $maker = User::query()->create([
        'name' => 'Synthetic Document Maker',
        'email' => 'm4-maker@example.test',
        'password' => Str::random(48),
        'platform_role' => 'platform_document_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    $checker = User::query()->create([
        'name' => 'Synthetic Document Checker',
        'email' => 'm4-checker@example.test',
        'password' => Str::random(48),
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    $scope = app(PostgresTenantScope::class);
    $tenantContext = app(TenantContext::class);
    $enterScope = function () use ($scope, $tenantContext, $tenantId, $institution, $campus): void {
        $scope->clear();
        $tenantContext->clear();
        $scope->activate($tenantId);
        $tenantContext->initialize($tenantId, $institution['id'], $campus['id']);
    };
    $leaveScope = function () use ($scope, $tenantContext): void {
        $scope->clear();
        $tenantContext->clear();
    };

    foreach ([
        ['kind' => 'student', 'subject' => $studentId, 'field' => 'student_id', 'number' => 'STU-2026-27-00001',
            'cards' => '/api/v1/sis/digital-id-cards', 'templates' => '/api/v1/sis/digital-id-card-templates'],
        ['kind' => 'staff', 'subject' => $employeeId, 'field' => 'employee_id', 'number' => 'M4-EMP-00001',
            'cards' => '/api/v1/operations/staff-digital-id-cards', 'templates' => '/api/v1/operations/staff-digital-id-card-templates'],
    ] as $journey) {
        $kind = $journey['kind'];
        $cards = $journey['cards'];
        $templates = $journey['templates'];
        $enterScope();
        try {
            $documents = app(GovernedDocumentOperations::class);
            $template = $documents->stageTemplate($maker, [
                'template_key' => 'm4-fresh-tenant-'.$kind.'-template',
                'version' => 1,
                'document_type' => $kind.'_id',
                'locale' => 'en',
                'page_profile' => 'label',
                'allowed_formats' => ['pdf'],
                'required_fields' => [$kind === 'student' ? 'student_number' : 'employee_number'],
                'digital_id_artwork' => 'preskool-blue',
                'layout_checksum' => hash('sha256', DigitalIdPdfRenderer::LAYOUT),
                'policy_checksum' => hash('sha256', 'synthetic m4 policy'),
            ])['data'];
            $templateId = (string) $template->id;
            expect($template->status)->toBe('staged');
        } finally {
            $leaveScope();
        }
        Auth::forgetGuards();
        $this->getJson($templates, $headers)->assertOk()->assertJsonMissing(['id' => $templateId]);
        $enterScope();
        try {
            expect(app(GovernedDocumentOperations::class)->approveTemplate(
                $checker, $templateId, hash('sha256', 'synthetic m4 template approval'),
            )->status)->toBe('approved');
        } finally {
            $leaveScope();
        }
        Auth::forgetGuards();
        $this->getJson($templates, $headers)->assertOk()->assertJsonFragment(['id' => $templateId]);
        $issue = [
            $journey['field'] => $journey['subject'],
            'template_id' => $templateId,
            'valid_until' => now()->addYear()->toDateString(),
        ];
        $issueHeaders = [...$headers, 'Idempotency-Key' => 'm4-fresh-issue-'.Str::uuid7()];
        Auth::forgetGuards();
        $card = $this->postJson($cards, $issue, $issueHeaders)->assertCreated()
            ->assertJsonPath('data.status', 'active')->assertJsonMissingPath('data.qr_payload');
        $cardId = (string) $card->json('data.id');
        Auth::forgetGuards();
        $this->postJson($cards, $issue, $issueHeaders)->assertOk()
            ->assertJsonPath('data.id', $cardId)->assertJsonPath('replayed', true);
        Auth::forgetGuards();
        $this->getJson($cards, $headers)->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $cardId)->assertJsonPath('data.0.subject_number', $journey['number'])
            ->assertJsonStructure(['data' => [['qr_released_at', 'subject_number', 'status']]])
            ->assertJsonPath('data.0.qr_released_at', null)
            ->assertJsonMissingPath('data.0.qr_payload')->assertJsonMissingPath('data.0.qr_token');
        $printHeaders = [...$headers, 'Idempotency-Key' => 'm4-fresh-print-'.Str::uuid7()];
        Auth::forgetGuards();
        $this->postJson($cards.'/'.$cardId.'/print', [], $printHeaders)->assertStatus(409);
        $releaseHeaders = [...$headers, 'Idempotency-Key' => 'm4-fresh-release-'.Str::uuid7()];
        Auth::forgetGuards();
        $release = $this->postJson($cards.'/'.$cardId.'/qr-release', [], $releaseHeaders)->assertOk();
        expect(strtolower((string) $release->headers->get('cache-control')))->toContain('no-store');
        $qr = (string) $release->json('data.qr_payload');
        expect($qr)->not->toBeEmpty();
        Auth::forgetGuards();
        $this->postJson($cards.'/'.$cardId.'/qr-release', [], $releaseHeaders)->assertOk()
            ->assertJsonPath('data.qr_payload', $qr)->assertJsonPath('replayed', true);
        Auth::forgetGuards();
        $this->postJson($cards.'/qr-verify', ['qr_payload' => $qr], $headers)->assertOk()->assertExactJson(['valid' => true]);
        Auth::forgetGuards();
        $print = $this->postJson($cards.'/'.$cardId.'/print', [], $printHeaders)->assertAccepted()
            ->assertJsonPath('data.status', 'queued');
        $renderId = (string) $print->json('data.render_id');
        Auth::forgetGuards();
        $this->postJson($cards.'/'.$cardId.'/print', [], $printHeaders)->assertOk()
            ->assertJsonPath('data.render_id', $renderId)->assertJsonPath('replayed', true);
        $view = $cards.'/'.$cardId.'/renders/'.$renderId.'/print';
        $download = $cards.'/'.$cardId.'/renders/'.$renderId.'/download';
        Auth::forgetGuards();
        $this->get($view, $headers)->assertStatus(409);

        // Execute the same queued job implementation in the isolated test
        // transaction; the canonical runtime gate separately proves the worker.
        $leaveScope();
        app()->call([new RenderDigitalId($tenantId, $institution['id'], $renderId, $kind), 'handle']);
        Auth::forgetGuards();
        $this->get($download, $headers)->assertStatus(409);
        $enterScope();
        try {
            $artifact = DB::table('tenant_document_artifacts')->where('render_job_id', $renderId)->firstOrFail();
            expect($artifact->status)->toBe('quarantined');
            $pdf = Storage::disk('local')->get('digital-id/'.$tenantId.'/'.$renderId.'.pdf');
            expect($pdf)->toBeString()->toStartWith('%PDF-')
                ->and(hash('sha256', (string) $pdf))->toBe($artifact->content_checksum);
            expect(app(GovernedDocumentOperations::class)->approveRelease(
                $checker, (string) $artifact->id, hash('sha256', 'synthetic m4 artifact approval'),
            )->status)->toBe('released');
        } finally {
            $leaveScope();
        }
        Auth::forgetGuards();
        $this->postJson($cards.'/'.$cardId.'/print', [], $printHeaders)->assertOk()
            ->assertJsonPath('data.render_id', $renderId)->assertJsonPath('data.status', 'rendered');
        Auth::forgetGuards();
        $this->get($view, $headers)->assertOk()
            ->assertSee('id="digital-id-pdf"', false)
            ->assertSee('data:application/pdf;base64,'.base64_encode((string) $pdf), false)
            ->assertHeader('cache-control', 'no-store, private');
        Auth::forgetGuards();
        $this->get($download, $headers)->assertOk()->assertHeader('content-type', 'application/pdf')
            ->assertHeader('cache-control', 'no-store, private')->assertContent((string) $pdf);

        $bulkHeaders = [...$headers, 'Idempotency-Key' => 'm4-fresh-bulk-'.Str::uuid7()];
        Auth::forgetGuards();
        $bulk = $this->postJson($cards.'/bulk-print', ['card_ids' => [$cardId]], $bulkHeaders)->assertAccepted();
        Auth::forgetGuards();
        $this->postJson($cards.'/bulk-print', ['card_ids' => [$cardId]], $bulkHeaders)->assertOk()
            ->assertJsonPath('data.0.render_id', $bulk->json('data.0.render_id'))->assertJsonPath('replayed', true);
        Auth::forgetGuards();
        $this->postJson($cards, $issue, [...$headers, 'Idempotency-Key' => 'm4-fresh-replace-'.Str::uuid7()])
            ->assertCreated();
        Auth::forgetGuards();
        $this->postJson($cards.'/qr-verify', ['qr_payload' => $qr], $headers)->assertOk()->assertExactJson(['valid' => false]);
        Auth::forgetGuards();
        $this->get($download, $headers)->assertStatus(409);
    }
    $enterScope();
    try {
        foreach (['students', 'employees', 'households', 'guardians', 'enrollments'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        foreach (['student_digital_id_cards', 'staff_digital_id_cards'] as $table) {
            $this->assertDatabaseCount($table, 2);
            $this->assertDatabaseHas($table, ['status' => 'replaced']);
            $this->assertDatabaseHas($table, ['status' => 'active']);
        }
        foreach (['legacy_record_links', 'tenant_import_plans', 'tenant_import_batches'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    } finally {
        $leaveScope();
    }
});
