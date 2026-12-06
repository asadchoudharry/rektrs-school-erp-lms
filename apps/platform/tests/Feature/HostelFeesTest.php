<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Actions\RecordFamilyPayment;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Models\FeePlanLine;
use App\Domain\Operations\Actions\ManageHostelFees;
use App\Domain\Operations\Models\HostelAllocation;
use App\Domain\Operations\Models\HostelRoom;
use App\Domain\Sis\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function hostelFeeFixture(string $label): array
{
    $r = runtimeTenantContext($label);
    $session = (string) Str::uuid7();
    DB::table('academic_sessions')->insert(['id' => $session, 'tenant_id' => $r['tenant_id'], 'institution_id' => $r['institution_id'], 'campus_id' => $r['campus_id'], 'code' => '2026-27', 'name' => '2026-27', 'starts_on' => '2026-08-01', 'ends_on' => '2027-06-30', 'status' => 'active', 'is_current' => true, 'created_at' => now(), 'updated_at' => now()]);
    app(TenantContext::class)->initialize(tenantId: $r['tenant_id'], institutionId: $r['institution_id'], campusId: $r['campus_id'], academicSessionId: $session);
    $student = Student::query()->create(['institution_id' => $r['institution_id'], 'student_number' => 'HOSTEL-FEE-001', 'given_name' => 'Synthetic', 'admitted_on' => '2026-08-01', 'status' => 'active']);
    $account = FamilyAccount::query()->create(['institution_id' => $r['institution_id'], 'account_number' => 'HOSTEL-FEE-ACCOUNT', 'currency' => 'PKR', 'status' => 'active', 'credit_limit_minor' => 0]);
    $plan = FeePlan::query()->create(['institution_id' => $r['institution_id'], 'campus_id' => $r['campus_id'], 'academic_session_id' => $session, 'name' => 'Hostel annual', 'code' => 'HOSTEL-ANNUAL', 'currency' => 'PKR', 'billing_frequency' => 'annual', 'status' => 'published', 'version' => 1, 'created_by' => $r['actor']->getKey(), 'published_at' => now(), 'published_by' => $r['actor']->getKey()]);
    FeePlanLine::query()->create(['fee_plan_id' => $plan->getKey(), 'fee_code' => 'HOSTEL', 'name' => 'Accommodation', 'amount_minor' => 250000, 'refundable' => false, 'optional' => false]);
    $room = HostelRoom::query()->create(['institution_id' => $r['institution_id'], 'campus_id' => $r['campus_id'], 'hostel_code' => 'HOSTEL-A', 'room_code' => 'ROOM-1', 'capacity' => 2, 'resident_policy' => 'school', 'status' => 'available']);
    $allocation = HostelAllocation::query()->create(['hostel_room_id' => $room->getKey(), 'student_id' => $student->getKey(), 'allocation_key' => 'hostel-fee-allocation-001', 'bed_code' => 'BED-1', 'guardian_evidence_hash' => hash('sha256', 'synthetic'), 'check_in_at' => now(), 'status' => 'approved']);
    $invoice = (string) Str::uuid7();
    $receipt = (string) Str::uuid7();
    foreach ([[$invoice, 'FINANCE_INVOICE', 'INV'], [$receipt, 'FINANCE_RECEIPT', 'REC']] as [$id, $code, $prefix]) {
        DB::table('tenant_number_sequences')->insert(['id' => $id, 'tenant_id' => $r['tenant_id'], 'sequence_key_hash' => hash('sha256', $code), 'sequence_code' => $code, 'scope_type' => 'institution', 'scope_id' => $r['institution_id'], 'reset_policy' => 'never', 'format_pattern' => $prefix.'-{period}-{number}', 'next_value' => 1, 'padding_width' => 5, 'version' => 1, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    return compact('r', 'student', 'account', 'plan', 'room', 'allocation', 'invoice', 'receipt');
}

it('configures a published Finance plan and posts one invoice through the existing charge ledger', function (): void {
    $f = hostelFeeFixture('hostel-fee-billing');
    $a = app(ManageHostelFees::class);
    $a->configure($f['r']['actor'], 'HOSTEL-A', (string) $f['plan']->getKey());
    $args = [$f['r']['actor'], (string) $f['allocation']->getKey(), '2026-27', '2026-08-01', '2026-08-15', $f['invoice'], 'hostel-invoice-idempotency-001', app(PostFamilyInvoice::class)];
    $one = $a->bill(...$args);
    $two = $a->bill(...$args);
    expect($one['replayed'])->toBeFalse()->and($two['replayed'])->toBeTrue()->and($two['charge']->getKey())->toBe($one['charge']->getKey())->and(DB::table('finance_documents')->count())->toBe(1)->and(DB::table('finance_ledger_entries')->where('entry_type', 'charge')->count())->toBe(1)->and(DB::table('hostel_fee_charges')->count())->toBe(1);
});

it('collects through Finance payment ledger and makes the hostel payment replay-safe', function (): void {
    $f = hostelFeeFixture('hostel-fee-payment');
    $a = app(ManageHostelFees::class);
    $a->configure($f['r']['actor'], 'HOSTEL-A', (string) $f['plan']->getKey());
    $bill = $a->bill($f['r']['actor'], (string) $f['allocation']->getKey(), '2026-27', '2026-08-01', '2026-08-15', $f['invoice'], 'hostel-invoice-idempotency-002', app(PostFamilyInvoice::class));
    $input = ['number_sequence_id' => $f['receipt'], 'period_key' => '2026-27', 'provider' => 'manual_cash', 'channel' => 'cash', 'currency' => 'PKR', 'amount_minor' => 100000];
    $one = $a->collect($f['r']['actor'], (string) $bill['charge']->getKey(), $input, 'hostel-payment-idempotency-001', app(RecordFamilyPayment::class));
    $two = $a->collect($f['r']['actor'], (string) $bill['charge']->getKey(), $input, 'hostel-payment-idempotency-001', app(RecordFamilyPayment::class));
    expect($one['replayed'])->toBeFalse()->and($two['replayed'])->toBeTrue()->and($two['payment']->getKey())->toBe($one['payment']->getKey())->and(DB::table('finance_payments')->count())->toBe(1)->and(DB::table('finance_ledger_entries')->where('entry_type', 'payment')->count())->toBe(1)->and(DB::table('hostel_fee_payments')->count())->toBe(1);
});

it('rejects billing without a resident family account', function (): void {
    $f = hostelFeeFixture('hostel-fee-no-account');
    $f['account']->delete();
    $a = app(ManageHostelFees::class);
    $a->configure($f['r']['actor'], 'HOSTEL-A', (string) $f['plan']->getKey());
    expect(fn () => $a->bill($f['r']['actor'], (string) $f['allocation']->getKey(), '2026-27', '2026-08-01', '2026-08-15', $f['invoice'], 'hostel-invoice-no-account-001', app(PostFamilyInvoice::class)))->toThrow(ValidationException::class);
});

it('forces RLS on all hostel fee tables and keeps schedules tenant scoped', function (): void {
    $f = hostelFeeFixture('hostel-fee-rls');
    $a = app(ManageHostelFees::class);
    $a->configure($f['r']['actor'], 'HOSTEL-A', (string) $f['plan']->getKey());
    foreach (['hostel_fee_schedules', 'hostel_fee_charges', 'hostel_fee_payments'] as $table) {
        $row = DB::selectOne("SELECT relrowsecurity::int AS enabled, relforcerowsecurity::int AS forced FROM pg_class WHERE oid = '{$table}'::regclass");
        expect((int) $row->enabled)->toBe(1)->and((int) $row->forced)->toBe(1);
    }
    $other = runtimeTenantContext('hostel-fee-other-tenant');
    expect($a->schedules($other['actor'])->count())->toBe(0);
});

it('enforces the composite tenant reference for hostel finance payments', function (): void {
    hostelFeeFixture('hostel-payment-composite-key');

    $foreign = DB::selectOne(
        "SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = 'hostel_fee_payments'::regclass AND conname = 'hostel_fee_payments_tenant_payment_foreign'",
    );
    expect($foreign)->not->toBeNull()
        ->and($foreign->definition)->toContain('FOREIGN KEY (tenant_id, finance_payment_id)')
        ->and($foreign->definition)->toContain('finance_payments(tenant_id, id)');

    $unique = DB::selectOne(
        "SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = 'finance_payments'::regclass AND conname = 'finance_payments_tenant_id_unique'",
    );
    expect($unique)->not->toBeNull()
        ->and($unique->definition)->toBe('UNIQUE (tenant_id, id)');
});

it('rejects a hostel collection for a different billing period without posting money', function (): void {
    $f = hostelFeeFixture('hostel-fee-period-mismatch');
    $action = app(ManageHostelFees::class);
    $action->configure($f['r']['actor'], 'HOSTEL-A', (string) $f['plan']->getKey());
    $bill = $action->bill($f['r']['actor'], (string) $f['allocation']->getKey(), '2026-27', '2026-08-01', '2026-08-15', $f['invoice'], 'hostel-invoice-period-001', app(PostFamilyInvoice::class));
    $input = ['number_sequence_id' => $f['receipt'], 'period_key' => '2027-28', 'provider' => 'manual_cash', 'channel' => 'cash', 'currency' => 'PKR', 'amount_minor' => 100000];

    expect(fn () => $action->collect($f['r']['actor'], (string) $bill['charge']->getKey(), $input, 'hostel-payment-period-001', app(RecordFamilyPayment::class)))->toThrow(ValidationException::class);

    expect(DB::table('finance_payments')->count())->toBe(0)
        ->and(DB::table('hostel_fee_payments')->count())->toBe(0)
        ->and(DB::table('finance_ledger_entries')->where('entry_type', 'payment')->count())->toBe(0)
        ->and((int) DB::table('finance_documents')->where('id', $bill['charge']->finance_document_id)->value('open_minor'))->toBe(250000);
});
