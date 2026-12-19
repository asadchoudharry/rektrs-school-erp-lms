<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(RefreshDatabase::class);

function cafeteriaOrderFixture(TestCase $test, string $label): array
{
    $runtime = runtimeTenantContext($label);
    $session = (string) Str::uuid7();

    DB::table('academic_sessions')->insert([
        'id' => $session, 'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'], 'campus_id' => $runtime['campus_id'],
        'code' => '2026-27', 'name' => 'Academic Session 2026-27',
        'starts_on' => '2026-08-01', 'ends_on' => '2027-06-30',
        'status' => 'active', 'is_current' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $session,
    );
    $runtime['headers']['X-Academic-Session-ID'] = $session;

    $householdId = (string) Str::uuid7();
    DB::table('households')->insert([
        'id' => $householdId, 'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'household_number' => 'HH-'.substr($householdId, 0, 8),
        'display_name' => 'Synthetic Family', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'household_id' => $householdId,
        'student_number' => 'CAF-'.substr((string) Str::uuid7(), 0, 8),
        'given_name' => 'Synthetic',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    $enrollmentId = (string) Str::uuid7();
    DB::table('enrollments')->insert([
        'id' => $enrollmentId, 'tenant_id' => $runtime['tenant_id'],
        'campus_id' => $runtime['campus_id'], 'academic_session_id' => $session,
        'academic_section_id' => $runtime['section_id'], 'student_id' => $student->getKey(),
        'status' => 'active', 'started_on' => '2026-08-01', 'ended_on' => null,
        'version' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $account = FamilyAccount::query()->create([
        'institution_id' => $runtime['institution_id'], 'household_id' => $householdId,
        'account_number' => 'FAM-'.substr((string) Str::uuid7(), 0, 8),
        'currency' => 'PKR', 'status' => 'active', 'credit_limit_minor' => 0,
    ]);

    $sequenceId = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $sequenceId, 'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', $label.'-invoice'),
        'sequence_code' => 'FINANCE_INVOICE', 'scope_type' => 'institution',
        'scope_id' => $runtime['institution_id'], 'reset_policy' => 'never',
        'format_pattern' => 'INV-{period}-{number}', 'next_value' => 1,
        'padding_width' => 5, 'version' => 1, 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $menu = $test->postJson('/api/v1/cafeteria/menus', [
        'name' => 'Lunch', 'request_key' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertCreated()->json('data.id');
    $item = $test->postJson('/api/v1/cafeteria/menu-items', [
        'menu_id' => $menu, 'name' => 'Rice meal', 'price_minor' => 12500,
        'request_key' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertCreated()->json('data.id');

    return [
        ...$runtime, 'session_id' => $session, 'enrollment_id' => $enrollmentId,
        'student' => $student, 'account' => $account, 'sequence_id' => $sequenceId,
        'menu' => $menu, 'item' => $item,
    ];
}

/** @param array<string, mixed> $fixture
 * @return array<string, mixed>
 */
function cafeteriaOrderPayload(array $fixture): array
{
    return [
        'student_id' => $fixture['student']->getKey(),
        'menu_id' => $fixture['menu'],
        'period_key' => '2026-27',
        'issued_on' => '2026-12-10',
        'due_on' => '2026-12-10',
        'items' => [['menu_item_id' => $fixture['item'], 'quantity' => 2]],
    ];
}

it('posts orders through the existing family invoice and account statement', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-invoice');
    $order = $this->withHeaders([...$f['headers'], 'Idempotency-Key' => 'cafeteria-order-invoice-0001'])
        ->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f))
        ->assertCreated()->assertJsonPath('data.total_minor', 25000)->json('data');

    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('finance_documents')->where('id', $order['finance_document_id'])->exists())->toBeTrue()
        ->and(DB::table('finance_ledger_entries')->where('finance_document_id', $order['finance_document_id'])->where('entry_type', 'charge')->exists())->toBeTrue();

    $this->getJson('/api/v1/finance/family-accounts/'.$f['account']->getKey(), $f['headers'])
        ->assertOk()->assertJsonPath('data.attributes.documents.0.id', $order['finance_document_id']);
});

it('replays an order without creating another invoice', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-replay');
    $headers = [...$f['headers'], 'Idempotency-Key' => 'cafeteria-order-replay-0001'];
    $id = $this->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f), $headers)
        ->assertCreated()->json('data.id');
    $this->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f), $headers)
        ->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('meta.replayed', true);

    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('cafeteria_orders')->count())->toBe(1)
        ->and(DB::table('finance_documents')->count())->toBe(1);
});

it('rejects invalid menu items before creating a finance invoice', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-invalid');
    $this->withHeaders([...$f['headers'], 'Idempotency-Key' => 'cafeteria-order-invalid-0001'])
        ->postJson('/api/v1/cafeteria/orders', [
            ...cafeteriaOrderPayload($f),
            'items' => [['menu_item_id' => (string) Str::uuid7(), 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('finance_documents')->count())->toBe(0);
});

it('records service exactly once', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-serve');
    $id = $this->withHeaders([...$f['headers'], 'Idempotency-Key' => 'cafeteria-order-serve-order-0001'])
        ->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f))->assertCreated()->json('data.id');
    $headers = [...$f['headers'], 'Idempotency-Key' => 'cafeteria-service-event-0000001'];
    $eventId = $this->postJson("/api/v1/cafeteria/orders/{$id}/serve", [], $headers)->assertCreated()->json('data.id');
    $this->postJson("/api/v1/cafeteria/orders/{$id}/serve", [], $headers)
        ->assertOk()->assertJsonPath('data.id', $eventId)->assertJsonPath('meta.replayed', true);

    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('cafeteria_food_service_events')->count())->toBe(1)
        ->and(DB::table('cafeteria_orders')->where('id', $id)->value('status'))->toBe('served');
});

it('returns only active enrolled students and campus catalog options', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-options');
    $this->getJson('/api/v1/cafeteria/orders/options', $f['headers'])
        ->assertOk()->assertJsonPath('data.period_key', '2026-27')
        ->assertJsonPath('data.currency', 'PKR')
        ->assertJsonPath('data.students.0.id', $f['student']->getKey())
        ->assertJsonPath('data.menus.0.id', $f['menu'])
        ->assertJsonPath('data.items.0.id', $f['item']);
});

it('rejects client-selected invoice sequence identifiers', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-client-sequence');
    $this->withHeaders([...$f['headers'], 'Idempotency-Key' => 'cafeteria-order-client-sequence-0001'])
        ->postJson('/api/v1/cafeteria/orders', [
            ...cafeteriaOrderPayload($f), 'number_sequence_id' => $f['sequence_id'],
        ])->assertUnprocessable()->assertJsonValidationErrors('number_sequence_id');
});

it('rejects a student without active enrollment in the selected campus session', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-ended-enrollment');
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    DB::table('enrollments')->where('id', $f['enrollment_id'])->update([
        'status' => 'withdrawn', 'ended_on' => '2026-12-01',
    ]);

    $this->withHeaders([...$f['headers'], 'Idempotency-Key' => 'cafeteria-ended-enrollment-0001'])
        ->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f))
        ->assertUnprocessable()->assertJsonValidationErrors('student_id');
});

it('rejects an order period different from the selected academic session', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-period-mismatch');
    $this->withHeaders([...$f['headers'], 'Idempotency-Key' => 'cafeteria-period-mismatch-0001'])
        ->postJson('/api/v1/cafeteria/orders', [
            ...cafeteriaOrderPayload($f), 'period_key' => '2025-26',
        ])->assertUnprocessable()->assertJsonValidationErrors('period_key');
});

it('fails closed when the institution has no active invoice sequence and permits a retry after configuration', function (): void {
    $f = cafeteriaOrderFixture($this, 'cafeteria-order-missing-sequence');
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    DB::table('tenant_number_sequences')
        ->where('id', $f['sequence_id'])
        ->update(['status' => 'inactive', 'updated_at' => now()]);

    $headers = [...$f['headers'], 'Idempotency-Key' => 'cafeteria-missing-sequence-0001'];
    $this->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f), $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('finance_sequence');

    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('cafeteria_orders')->count())->toBe(0)
        ->and(DB::table('cafeteria_order_lines')->count())->toBe(0)
        ->and(DB::table('finance_documents')->count())->toBe(0)
        ->and(DB::table('finance_ledger_entries')->count())->toBe(0)
        ->and(DB::table('tenant_number_allocations')->where('sequence_id', $f['sequence_id'])->count())->toBe(0);

    DB::table('tenant_number_sequences')
        ->where('id', $f['sequence_id'])
        ->update(['status' => 'active', 'updated_at' => now()]);

    $orderId = $this->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f), $headers)
        ->assertCreated()->json('data.id');
    $this->postJson('/api/v1/cafeteria/orders', cafeteriaOrderPayload($f), $headers)
        ->assertOk()->assertJsonPath('data.id', $orderId)->assertJsonPath('meta.replayed', true);

    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('cafeteria_orders')->count())->toBe(1)
        ->and(DB::table('finance_documents')->count())->toBe(1)
        ->and(DB::table('tenant_number_allocations')->where('sequence_id', $f['sequence_id'])->count())->toBe(1);
});

it('registers cafeteria abilities from tenant membership permissions', function (): void {
    $f = runtimeTenantContext('cafeteria-gates');
    foreach ([
        'cafeteria.catalog.read', 'cafeteria.catalog.manage', 'cafeteria.orders.read',
        'cafeteria.orders.create', 'cafeteria.orders.serve',
    ] as $permission) {
        expect(Gate::forUser($f['actor'])->allows($permission))->toBeTrue($permission);
    }
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())
        ->update(['permissions' => json_encode(['cafeteria.catalog.read'], JSON_THROW_ON_ERROR)]);
    expect(Gate::forUser($f['actor'])->allows('cafeteria.catalog.read'))->toBeTrue()
        ->and(Gate::forUser($f['actor'])->allows('cafeteria.orders.create'))->toBeFalse();
});

it('does not introduce a separate cafeteria wallet or money ledger', function (): void {
    cafeteriaOrderFixture($this, 'cafeteria-no-wallet');
    expect(DB::getSchemaBuilder()->hasTable('cafeteria_wallets'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasTable('cafeteria_money_ledger'))->toBeFalse();
});
