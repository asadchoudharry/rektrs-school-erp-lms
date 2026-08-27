<?php

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function admissionsFinanceWorkspaceSession(array $runtime): string
{
    $academicSessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $academicSessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $academicSessionId,
    );

    return $academicSessionId;
}

/** @param array<string, mixed> $runtime */
function admissionsFinanceWorkspaceSequence(
    array $runtime,
    string $code,
    string $scopeType,
    string $scopeId,
    string $label,
): string {
    $id = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $id,
        'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', "workspace-{$label}-{$code}"),
        'sequence_code' => $code,
        'scope_type' => $scopeType,
        'scope_id' => $scopeId,
        'reset_policy' => 'never',
        'format_pattern' => "{$code}-{period}-{number}",
        'next_value' => 41,
        'padding_width' => 5,
        'version' => 3,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('returns only minimum workspace context and exact active numbering references', function (): void {
    $runtime = runtimeTenantContext('admissions-finance-workspace-context');
    $academicSessionId = admissionsFinanceWorkspaceSession($runtime);
    $headers = [
        ...$runtime['headers'],
        'X-Academic-Session-ID' => $academicSessionId,
    ];

    $expected = [
        'ADMISSION_APPLICATION' => admissionsFinanceWorkspaceSequence($runtime, 'ADMISSION_APPLICATION', 'institution', $runtime['institution_id'], 'admission'),
        'STUDENT' => admissionsFinanceWorkspaceSequence($runtime, 'STUDENT', 'tenant', $runtime['tenant_id'], 'student'),
        'HOUSEHOLD' => admissionsFinanceWorkspaceSequence($runtime, 'HOUSEHOLD', 'tenant', $runtime['tenant_id'], 'household'),
        'FAMILY_ACCOUNT' => admissionsFinanceWorkspaceSequence($runtime, 'FAMILY_ACCOUNT', 'tenant', $runtime['tenant_id'], 'family'),
        'FINANCE_INVOICE' => admissionsFinanceWorkspaceSequence($runtime, 'FINANCE_INVOICE', 'institution', $runtime['institution_id'], 'invoice'),
        'FINANCE_RECEIPT' => admissionsFinanceWorkspaceSequence($runtime, 'FINANCE_RECEIPT', 'institution', $runtime['institution_id'], 'receipt'),
    ];
    admissionsFinanceWorkspaceSequence($runtime, 'FINANCE_INVOICE', 'institution', (string) Str::uuid7(), 'foreign-scope');
    admissionsFinanceWorkspaceSequence($runtime, 'UNRELATED_SEQUENCE', 'tenant', $runtime['tenant_id'], 'unrelated');

    DB::table('admission_campaigns')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'name' => 'Fall Intake',
        'code' => 'FALL-2026',
        'opens_on' => '2026-07-01',
        'closes_on' => '2026-09-15',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->withHeaders($headers)->getJson('/api/v1/finance/workspace-context');
    $response->assertOk()
        ->assertJsonPath('data.type', 'admissions_finance_workspace_contexts')
        ->assertJsonPath('data.attributes.academic_session.code', '2026-27')
        ->assertJsonPath('data.attributes.admission_campaigns.0.code', 'FALL-2026')
        ->assertJsonPath('data.attributes.number_sequences.ADMISSION_APPLICATION.id', $expected['ADMISSION_APPLICATION'])
        ->assertJsonPath('data.attributes.number_sequences.STUDENT.id', $expected['STUDENT'])
        ->assertJsonPath('data.attributes.number_sequences.HOUSEHOLD.id', $expected['HOUSEHOLD'])
        ->assertJsonPath('data.attributes.number_sequences.FAMILY_ACCOUNT.id', $expected['FAMILY_ACCOUNT'])
        ->assertJsonPath('data.attributes.number_sequences.FINANCE_INVOICE.id', $expected['FINANCE_INVOICE'])
        ->assertJsonPath('data.attributes.number_sequences.FINANCE_RECEIPT.id', $expected['FINANCE_RECEIPT'])
        ->assertJsonPath('data.attributes.capabilities.convert_application', true);

    $capabilities = $response->json('data.attributes.capabilities');
    expect($capabilities)->toBeArray()
        ->and($capabilities['request_period_close'])->toBeBool()
        ->and($capabilities['approve_reminders'])->toBeBool();

    $payload = $response->json('data.attributes.number_sequences');
    expect($payload)->toBeArray()
        ->and(array_keys($payload))->not->toContain('UNRELATED_SEQUENCE');
    foreach ($payload as $sequence) {
        expect(array_keys($sequence))->toEqualCanonicalizing(['id', 'code']);
    }

    $encoded = json_encode($response->json(), JSON_THROW_ON_ERROR);
    expect($encoded)->not->toContain('next_value')
        ->not->toContain('sequence_key_hash')
        ->not->toContain('format_pattern')
        ->not->toContain('allocation');
});
