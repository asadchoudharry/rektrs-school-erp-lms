<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Actions\SubmitAttendanceRegister;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FinanceDocument;
use App\Domain\Sis\Models\Enrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function guardianRecordsFixture(string $label): array
{
    $f = parentPortalFixture($label);
    $c = $f['context'];
    $session = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $session, 'tenant_id' => $c['tenant_id'], 'institution_id' => $c['institution_id'],
        'campus_id' => $c['campus_id'], 'code' => 'P4B', 'name' => 'Synthetic Session',
        'starts_on' => '2026-08-01', 'ends_on' => '2027-06-30', 'status' => 'active',
        'is_current' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(tenantId: $c['tenant_id'], institutionId: $c['institution_id'], campusId: $c['campus_id'], academicSessionId: $session);
    Sanctum::actingAs($c['actor'], ["tenant:{$c['tenant_id']}", 'tenant:access']);
    $entries = [];
    foreach ($f['students'] as $index => $student) {
        $enrollment = Enrollment::query()->create([
            'campus_id' => $c['campus_id'], 'academic_session_id' => $session,
            'academic_section_id' => $c['section_id'], 'student_id' => $student->getKey(),
            'roll_number' => (string) ($index + 1), 'status' => 'active', 'started_on' => '2026-08-01', 'version' => 1,
        ]);
        $entries[] = [
            'enrollment_id' => $enrollment->getKey(), 'status' => $index === 0 ? 'present' : 'absent',
            'source' => 'manual', 'recorded_at' => '2026-09-13T08:00:00+05:00',
        ];
    }
    app(SubmitAttendanceRegister::class)->handle($c['actor'], [
        'academic_section_id' => $c['section_id'], 'attendance_on' => '2026-09-13', 'scope' => 'daily', 'entries' => $entries,
    ], 'p4b-attendance-'.$label);
    $account = FamilyAccount::query()->create([
        'institution_id' => $c['institution_id'], 'household_id' => $f['students'][0]->household_id,
        'account_number' => 'P4B-ACCOUNT', 'currency' => 'PKR', 'status' => 'active', 'credit_limit_minor' => 0,
    ]);
    foreach ($f['students'] as $index => $student) {
        FinanceDocument::query()->create([
            'institution_id' => $c['institution_id'], 'campus_id' => $c['campus_id'],
            'family_account_id' => $account->getKey(), 'student_id' => $student->getKey(),
            'document_number' => 'P4B-'.$index, 'document_type' => 'invoice', 'currency' => 'PKR',
            'subtotal_minor' => 10000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 10000,
            'open_minor' => 10000, 'status' => 'open', 'issued_on' => '2026-08-01', 'due_on' => '2026-08-15',
        ]);
    }
    DB::table('student_guardians')->where('guardian_id', $f['guardian']->getKey())
        ->where('student_id', $f['students'][0]->getKey())->update(['has_financial_responsibility' => true]);
    Sanctum::actingAs($f['user'], ["tenant:{$c['tenant_id']}", 'tenant:access']);

    return [...$f, 'headers' => [...$c['headers'], 'X-Academic-Session-ID' => $session]];
}

it('returns only selected learner attendance and financially authorized invoice', function (): void {
    $f = guardianRecordsFixture('p4b-own');
    $this->getJson('/api/v1/sis/portal/students/'.$f['students'][0]->getKey().'/records', $f['headers'])
        ->assertOk()->assertJsonCount(1, 'data.attributes.attendance')
        ->assertJsonPath('data.attributes.attendance.0.status', 'present')
        ->assertJsonPath('data.attributes.finance_allowed', true)
        ->assertJsonCount(1, 'data.attributes.invoices')
        ->assertJsonPath('data.attributes.invoices.0.document_number', 'P4B-0')
        ->assertJsonPath('data.attributes.invoices.0.open_minor', 10000);
});

it('withholds finance for linked child without financial authority', function (): void {
    $f = guardianRecordsFixture('p4b-no-finance');
    $this->getJson('/api/v1/sis/portal/students/'.$f['students'][1]->getKey().'/records', $f['headers'])
        ->assertOk()->assertJsonPath('data.attributes.attendance.0.status', 'absent')
        ->assertJsonPath('data.attributes.finance_allowed', false)->assertJsonCount(0, 'data.attributes.invoices');
});

it('denies unrelated learner in same household', function (): void {
    $f = guardianRecordsFixture('p4b-unrelated');
    $this->getJson('/api/v1/sis/portal/students/'.$f['students'][2]->getKey().'/records', $f['headers'])->assertNotFound();
});

it('denies reads after relationship revocation', function (): void {
    $f = guardianRecordsFixture('p4b-revoked');
    DB::table('student_guardians')->where('guardian_id', $f['guardian']->getKey())
        ->where('student_id', $f['students'][0]->getKey())->delete();
    $this->getJson('/api/v1/sis/portal/students/'.$f['students'][0]->getKey().'/records', $f['headers'])->assertNotFound();
});

it('rejects invalid pagination', function (): void {
    $f = guardianRecordsFixture('p4b-page');
    $this->getJson('/api/v1/sis/portal/students/'.$f['students'][0]->getKey().'/records?page=0', $f['headers'])->assertUnprocessable();
});
