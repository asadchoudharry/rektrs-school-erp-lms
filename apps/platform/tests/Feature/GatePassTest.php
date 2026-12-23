<?php

use App\Domain\Operations\Models\FrontOfficeVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function gatePassFixture(array $runtime, bool $expired = false): FrontOfficeVisit
{
    return FrontOfficeVisit::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'visit_key' => 'gate-pass-test-0001',
        'visitor_reference_hash' => hash('sha256', 'synthetic-visitor'),
        'purpose_code' => 'meeting',
        'gate_pass_number' => 'GP-TEST-001',
        'allowed_areas' => ['reception'],
        'consent_basis' => 'legitimate_interest',
        'status' => 'expected',
        'expected_at' => now()->subHours(2),
        'retention_expires_at' => $expired ? now()->subHour() : now()->addDay(),
        'recorded_by' => $runtime['actor']->getKey(),
    ]);
}

it('P3-T17 T19 lists existing passes and governs transitions and exact replay', function (): void {
    $runtime = runtimeTenantContext('p3-gate-pass');
    $visit = gatePassFixture($runtime);
    $url = '/api/v1/operations/front-office/gate-passes';
    $id = $visit->getKey();
    $this->getJson($url.'?q=GP-TEST&per_page=1', $runtime['headers'])->assertOk()->assertJsonPath('total', 1);
    $this->getJson($url.'/'.$id, $runtime['headers'])->assertOk()->assertJsonMissingPath('data.visitor_reference_hash');
    $input = ['to_status' => 'checked_in', 'evidence_checksum' => hash('sha256', 'entry')];
    $this->postJson($url.'/'.$id.'/transitions', [...$input, 'to_status' => 'checked_out'], $runtime['headers'])->assertUnprocessable();
    $this->postJson($url.'/'.$id.'/transitions', $input, $runtime['headers'])->assertOk()->assertJsonPath('data.status', 'checked_in');
    $this->postJson($url.'/'.$id.'/transitions', $input, $runtime['headers'])->assertOk();
    $this->postJson($url.'/'.$id.'/transitions', [...$input, 'evidence_checksum' => hash('sha256', 'different')], $runtime['headers'])->assertUnprocessable();
    $this->postJson($url.'/'.$id.'/transitions', [...$input, 'to_status' => 'checked_out'], $runtime['headers'])->assertOk()->assertJsonPath('data.status', 'checked_out');
    activateTestTenantContext($runtime);
    expect(DB::table('audit_events')->where('aggregate_id', $id)->count())->toBe(2);
});

it('P3-T19 denies expired entry and malformed transition input', function (): void {
    $runtime = runtimeTenantContext('p3-gate-expired');
    $visit = gatePassFixture($runtime, true);
    $url = '/api/v1/operations/front-office/gate-passes/'.$visit->getKey().'/transitions';
    $this->postJson($url, ['to_status' => 'checked_in', 'evidence_checksum' => 'invalid'], $runtime['headers'])->assertUnprocessable();
    $this->postJson($url, ['to_status' => 'checked_in', 'evidence_checksum' => hash('sha256', 'entry')], $runtime['headers'])->assertUnprocessable();
});

it('P3-T20 denies foreign pass access and unauthorized transitions', function (): void {
    $first = runtimeTenantContext('p3-gate-first');
    $visit = gatePassFixture($first);
    $second = runtimeTenantContext('p3-gate-second');
    $url = '/api/v1/operations/front-office/gate-passes/'.$visit->getKey();
    $input = ['to_status' => 'checked_in', 'evidence_checksum' => hash('sha256', 'entry')];
    $this->getJson($url, $second['headers'])->assertNotFound();
    $this->postJson($url.'/transitions', $input, $second['headers'])->assertNotFound();
    activateTestTenantContext($second);
    DB::table('tenant_memberships')->where('user_id', $second['actor']->getKey())->update(['permissions' => json_encode(['operations.front_office.read'], JSON_THROW_ON_ERROR)]);
    $this->postJson($url.'/transitions', $input, $second['headers'])->assertForbidden();
});

it('P3-T18 rejects duplicate tenant pass numbers and changed issuance replays', function (): void {
    $runtime = runtimeTenantContext('p3-gate-issuance');
    $url = '/api/v1/operations/front-office/visits';
    $input = [
        'visit_key' => 'gate-issuance-key-0001',
        'visitor_reference_hash' => hash('sha256', 'synthetic-visitor'),
        'purpose_code' => 'meeting',
        'gate_pass_number' => 'GP-ISSUE-001',
        'allowed_areas' => ['reception'],
        'consent_basis' => 'legitimate_interest',
        'expected_at' => now()->startOfSecond()->toIso8601String(),
        'retention_expires_at' => now()->addDay()->startOfSecond()->toIso8601String(),
    ];

    $this->postJson($url, $input, $runtime['headers'])->assertSuccessful();
    $this->postJson($url, $input, $runtime['headers'])->assertSuccessful();
    $this->postJson($url, [...$input, 'purpose_code' => 'changed'], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('visit_key');
    $this->postJson($url, [...$input, 'visit_key' => 'gate-issuance-key-0002'], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('gate_pass_number');

    activateTestTenantContext($runtime);
    expect(FrontOfficeVisit::query()->where('gate_pass_number', 'GP-ISSUE-001')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'operations.front_office.visit_registered')->count())->toBe(1);

    $other = runtimeTenantContext('p3-gate-issuance-other');
    $this->postJson($url, $input, $other['headers'])->assertSuccessful();
});
