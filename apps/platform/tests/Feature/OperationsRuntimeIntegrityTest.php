<?php

use App\Domain\Operations\Actions\DecidePayrollRun;
use App\Domain\Operations\Actions\IssueLibraryLoan;
use App\Domain\Operations\Actions\RecordInventoryMovement;
use App\Domain\Operations\Actions\RecordTransportBoardingEvent;
use App\Domain\Operations\Models\InventoryItem;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\PayrollPeriod;
use App\Domain\Operations\Models\PayrollRun;
use App\Domain\Operations\Models\TransportAssignment;
use App\Domain\Operations\Models\TransportRoute;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function operationsRuntimeActor(array $runtime): User
{
    $operator = User::query()->create([
        'name' => 'Operations Runtime Operator',
        'email' => 'operations-operator-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);

    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $operator->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $operator;
}

it('binds inventory movement replay to the original item actor and evidence', function (): void {
    $runtime = runtimeTenantContext('operations-inventory-replay');
    $operator = operationsRuntimeActor($runtime);
    $item = InventoryItem::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'item_code' => 'INV-RUNTIME-001',
        'name' => 'Runtime stock',
        'unit_code' => 'EA',
        'store_code' => 'MAIN',
        'quantity_on_hand' => 10,
        'reorder_level' => 2,
        'unit_cost_minor' => 1000,
        'status' => 'active',
    ]);

    $input = [
        'movement_key' => 'inventory-runtime-movement-0001',
        'movement_type' => 'issue',
        'quantity' => 3,
        'purpose_code' => 'classroom',
        'evidence_checksum' => hash('sha256', 'inventory-evidence-one'),
        'posted_at' => '2026-09-28T10:00:00+05:00',
    ];
    $action = app(RecordInventoryMovement::class);

    $first = $action->handle($operator, $item, $input);
    $replayed = $action->handle($operator, $item, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['movement']->getKey())->toBe($first['movement']->getKey())
        ->and((int) $item->refresh()->quantity_on_hand)->toBe(7)
        ->and(DB::table('inventory_movements')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'operations.inventory.movement_posted')->count())->toBe(1);

    expect(fn () => $action->handle(
        $operator,
        $item,
        [...$input, 'quantity' => 4],
    ))->toThrow(
        ValidationException::class,
        'Inventory movement replay does not match the original item, actor or evidence.',
    );

    expect((int) $item->refresh()->quantity_on_hand)->toBe(7);
});

it('binds library loan replay to accession borrower actor and evidence', function (): void {
    $runtime = runtimeTenantContext('operations-library-replay');
    $operator = operationsRuntimeActor($runtime);
    $item = LibraryItem::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'accession_number' => 'LIB-RUNTIME-001',
        'barcode' => 'BAR-RUNTIME-001',
        'title' => 'Runtime Library Book',
        'status' => 'available',
        'replacement_cost_minor' => 50000,
    ]);
    $borrowerId = (string) Str::uuid7();
    $input = [
        'borrower_type' => 'student',
        'borrower_id' => $borrowerId,
        'loan_key' => 'library-runtime-loan-0001',
        'issued_at' => '2026-09-28T10:00:00+05:00',
        'due_at' => '2026-10-12T10:00:00+05:00',
        'condition_out_checksum' => hash('sha256', 'library-condition-one'),
    ];
    $action = app(IssueLibraryLoan::class);

    $first = $action->handle($operator, $item, $input);
    $replayed = $action->handle($operator, $item, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($item->refresh()->status)->toBe('on_loan')
        ->and(DB::table('library_loans')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'operations.library.loan_issued')->count())->toBe(1);

    expect(fn () => $action->handle(
        $operator,
        $item,
        [...$input, 'condition_out_checksum' => hash('sha256', 'changed-condition')],
    ))->toThrow(
        ValidationException::class,
        'Library loan replay does not match the original accession, borrower, actor or evidence.',
    );
});

it('binds transport event replay to assignment actor and provider evidence', function (): void {
    $runtime = runtimeTenantContext('operations-transport-replay');
    $operator = operationsRuntimeActor($runtime);
    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'TRANS-STUDENT-001',
        'given_name' => 'Sara',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    $route = TransportRoute::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'route_code' => 'ROUTE-RUNTIME-001',
        'name' => 'Runtime Route',
        'timezone' => 'Asia/Karachi',
        'capacity' => 40,
        'stops' => [['code' => 'STOP-A']],
        'status' => 'active',
    ]);
    $assignment = TransportAssignment::query()->create([
        'transport_route_id' => $route->getKey(),
        'student_id' => $student->getKey(),
        'assignment_key' => 'transport-runtime-assignment-0001',
        'pickup_stop_code' => 'STOP-A',
        'dropoff_stop_code' => 'STOP-A',
        'guardian_permission_hash' => hash('sha256', 'guardian-permission'),
        'starts_on' => '2026-09-01',
        'status' => 'active',
    ]);
    $input = [
        'event_key' => 'transport-runtime-event-0001',
        'event_type' => 'boarded',
        'source' => 'device',
        'stop_code' => 'STOP-A',
        'device_reference_hash' => hash('sha256', 'device-one'),
        'payload_checksum' => hash('sha256', 'payload-one'),
        'occurred_at' => '2026-09-28T07:30:00+05:00',
    ];
    $action = app(RecordTransportBoardingEvent::class);

    $first = $action->handle($operator, $assignment, $input);
    $replayed = $action->handle($operator, $assignment, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and(DB::table('transport_boarding_events')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('aggregate_type', 'transport_boarding_event')->count())->toBe(1);

    expect(fn () => $action->handle(
        $operator,
        $assignment,
        [...$input, 'payload_checksum' => hash('sha256', 'changed-payload')],
    ))->toThrow(
        ValidationException::class,
        'Transport event replay does not match the original assignment, actor or provider evidence.',
    );
});

it('allows exact payroll decision replay while preserving maker checker evidence', function (): void {
    $runtime = runtimeTenantContext('operations-payroll-replay');
    $operator = operationsRuntimeActor($runtime);

    $preparer = User::query()->create([
        'name' => 'Payroll Preparer',
        'email' => 'payroll-preparer-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);
    $period = PayrollPeriod::query()->create([
        'institution_id' => $runtime['institution_id'],
        'period_key' => '2026-09',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-30',
        'currency' => 'PKR',
        'status' => 'open',
    ]);
    $run = PayrollRun::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'payroll_period_id' => $period->getKey(),
        'run_key' => 'payroll-runtime-run-0001',
        'status' => 'review_ready',
        'gross_minor' => 100000,
        'deduction_minor' => 10000,
        'net_minor' => 90000,
        'employee_count' => 1,
        'input_checksum' => hash('sha256', 'payroll-input'),
        'control_checksum' => hash('sha256', 'payroll-control'),
        'prepared_by' => $preparer->getKey(),
    ]);
    $action = app(DecidePayrollRun::class);

    $first = $action->handle($operator, $run, 'approved');
    $replayed = $action->handle($operator, $first, 'approved');

    expect($first->status)->toBe('approved')
        ->and($replayed->status)->toBe('approved')
        ->and(DB::table('audit_events')->where('action', 'operations.payroll.approved')->count())->toBe(1);

    expect(fn () => $action->handle($operator, $replayed, 'rejected'))
        ->toThrow(ValidationException::class, 'Only a review-ready payroll run may be decided.');
});
