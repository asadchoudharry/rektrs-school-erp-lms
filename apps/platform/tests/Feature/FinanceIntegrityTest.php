<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Actions\ProcessPaymentGatewayEvent;
use App\Domain\Finance\Actions\PublishFeePlan;
use App\Domain\Finance\Actions\RecordFamilyPayment;
use App\Domain\Finance\Contracts\PaymentGatewayVerifier;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Models\FinanceDocument;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('rejects a foreign-tenant student reference before invoice posting', function (): void {
    $tenantA = runtimeTenantContext('finance-reference-a');
    $foreignStudent = Student::query()->create([
        'institution_id' => $tenantA['institution_id'],
        'student_number' => 'FOREIGN-001',
        'given_name' => 'Foreign',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    $tenantB = runtimeTenantContext('finance-reference-b');
    $account = FamilyAccount::query()->create([
        'institution_id' => $tenantB['institution_id'],
        'account_number' => 'FAMILY-B-001',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
    ]);

    expect(fn () => app(PostFamilyInvoice::class)->handle($tenantB['actor'], $account, [
        'student_id' => $foreignStudent->getKey(),
        'currency' => 'PKR',
        'issued_on' => '2026-08-01',
        'due_on' => '2026-08-15',
        'lines' => [[
            'line_code' => 'MANUAL',
            'description' => 'Manual charge',
            'unit_amount_minor' => 1000,
        ]],
    ], 'finance-foreign-student-0001'))->toThrow(
        ValidationException::class,
        'Invoice references are unavailable in the active tenant and institution.',
    );
});

it('allocates one server invoice number, replays the exact request and rejects key drift', function (): void {
    $runtime = runtimeTenantContext('finance-invoice-replay');
    $account = FamilyAccount::query()->create([
        'institution_id' => $runtime['institution_id'],
        'account_number' => 'FAMILY-REPLAY-001',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
    ]);
    $sequenceId = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $sequenceId,
        'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', 'finance-invoice-replay-sequence'),
        'sequence_code' => 'FINANCE_INVOICE',
        'scope_type' => 'institution',
        'scope_id' => $runtime['institution_id'],
        'reset_policy' => 'never',
        'format_pattern' => 'INV-{period}-{number}',
        'next_value' => 1,
        'padding_width' => 5,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $input = [
        'number_sequence_id' => $sequenceId,
        'period_key' => '2026-27',
        'currency' => 'PKR',
        'issued_on' => '2026-08-01',
        'due_on' => '2026-08-15',
        'lines' => [[
            'line_code' => 'TUITION',
            'description' => 'August tuition',
            'unit_amount_minor' => 125000,
        ]],
    ];
    $key = 'finance-invoice-replay-0001';
    $action = app(PostFamilyInvoice::class);

    $first = $action->handle($runtime['actor'], $account, $input, $key);
    $second = $action->handle($runtime['actor'], $account, $input, $key);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['document']->getKey())->toBe($first['document']->getKey())
        ->and($first['document']->document_number)->toBe('INV-2026-27-00001')
        ->and(DB::table('tenant_number_allocations')->count())->toBe(1)
        ->and(DB::table('finance_documents')->count())->toBe(1)
        ->and(DB::table('finance_ledger_entries')->where('entry_type', 'charge')->count())->toBe(1)
        ->and((int) DB::table('tenant_number_sequences')->where('id', $sequenceId)->value('next_value'))->toBe(2);

    $changed = $input;
    $changed['lines'][0]['unit_amount_minor'] = 125001;

    expect(fn () => $action->handle($runtime['actor'], $account, $changed, $key))
        ->toThrow(ValidationException::class, 'Invoice replay payload does not match the original request.');
});

it('allocates one server receipt, applies one payment and rejects replay drift', function (): void {
    $runtime = runtimeTenantContext('finance-payment-replay');
    $account = FamilyAccount::query()->create([
        'institution_id' => $runtime['institution_id'],
        'account_number' => 'FAMILY-PAYMENT-001',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
    ]);
    $document = FinanceDocument::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'family_account_id' => $account->getKey(),
        'document_number' => 'LEGACY-INVOICE-001',
        'document_type' => 'invoice',
        'currency' => 'PKR',
        'subtotal_minor' => 125000,
        'discount_minor' => 0,
        'tax_minor' => 0,
        'total_minor' => 125000,
        'open_minor' => 125000,
        'status' => 'open',
        'issued_on' => '2026-08-01',
        'due_on' => '2026-08-15',
    ]);
    $sequenceId = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $sequenceId,
        'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', 'finance-payment-replay-sequence'),
        'sequence_code' => 'FINANCE_RECEIPT',
        'scope_type' => 'institution',
        'scope_id' => $runtime['institution_id'],
        'reset_policy' => 'never',
        'format_pattern' => 'REC-{period}-{number}',
        'next_value' => 1,
        'padding_width' => 5,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $input = [
        'number_sequence_id' => $sequenceId,
        'period_key' => '2026-27',
        'provider' => 'manual_cash',
        'channel' => 'cash',
        'currency' => 'PKR',
        'amount_minor' => 50000,
        'received_at' => '2026-08-01T10:00:00+05:00',
        'allocations' => [[
            'finance_document_id' => $document->getKey(),
            'amount_minor' => 50000,
        ]],
    ];
    $key = 'finance-payment-replay-0001';
    $action = app(RecordFamilyPayment::class);

    $first = $action->handle($runtime['actor'], $account, $input, $key);
    $second = $action->handle($runtime['actor'], $account, $input, $key);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['payment']->getKey())->toBe($first['payment']->getKey())
        ->and($first['payment']->receipt_number)->toBe('REC-2026-27-00001')
        ->and(DB::table('tenant_number_allocations')->count())->toBe(1)
        ->and(DB::table('finance_payments')->count())->toBe(1)
        ->and(DB::table('finance_payment_allocations')->count())->toBe(1)
        ->and(DB::table('finance_ledger_entries')->where('entry_type', 'payment')->count())->toBe(1)
        ->and((int) $document->refresh()->open_minor)->toBe(75000)
        ->and((int) DB::table('tenant_number_sequences')->where('id', $sequenceId)->value('next_value'))->toBe(2);

    $changed = $input;
    $changed['amount_minor'] = 50001;

    expect(fn () => $action->handle($runtime['actor'], $account, $changed, $key))
        ->toThrow(ValidationException::class, 'Payment replay payload does not match the original request.');
});

it('serializes gateway event identity and rejects a changed replay payload', function (): void {
    $runtime = runtimeTenantContext('finance-gateway-replay');
    $verifier = new class implements PaymentGatewayVerifier
    {
        public function verify(string $provider, array $payload, string $signature): bool
        {
            return $signature === 'valid-signature';
        }

        public function normalize(string $provider, array $payload): array
        {
            return [
                'event_id' => 'provider-event-0001',
                'event_type' => 'payment.pending',
                'status' => 'pending',
            ];
        }
    };
    $action = app(ProcessPaymentGatewayEvent::class);
    $payload = ['provider_amount' => 50000, 'provider_currency' => 'PKR'];

    $first = $action->handle($runtime['actor'], 'sandbox', $payload, 'valid-signature', $verifier);
    $second = $action->handle($runtime['actor'], 'sandbox', $payload, 'valid-signature', $verifier);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['event']->getKey())->toBe($first['event']->getKey())
        ->and(DB::table('payment_gateway_events')->count())->toBe(1)
        ->and(DB::table('finance_outbox')->count())->toBe(1);

    $changed = $payload;
    $changed['provider_amount'] = 50001;

    expect(fn () => $action->handle($runtime['actor'], 'sandbox', $changed, 'valid-signature', $verifier))
        ->toThrow(ValidationException::class, 'Gateway event replay payload does not match the original event.');
});

it('serializes an absent fee-plan identity before staging', function (): void {
    $runtime = runtimeTenantContext('finance-plan-lock');
    $identity = "{$runtime['tenant_id']}:GRADE-6-ANNUAL:1";
    $primary = DB::connection();

    Config::set('database.connections.pgsql_concurrent', Config::get('database.connections.pgsql'));
    DB::purge('pgsql_concurrent');
    $secondary = DB::connection('pgsql_concurrent');

    $primary->beginTransaction();
    try {
        $primary->select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            [$identity],
        );
        $secondary->statement("SET lock_timeout TO '100ms'");

        expect(fn (): array => $secondary->select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            [$identity],
        ))->toThrow(QueryException::class);
    } finally {
        $primary->rollBack();
    }

    $secondary->statement("SET lock_timeout TO '1s'");
    $secondary->transaction(fn (): array => $secondary->select(
        'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
        [$identity],
    ));
    DB::purge('pgsql_concurrent');
});

it('binds fee-plan maker identity to the server and requires an independent publisher', function (): void {
    $runtime = runtimeTenantContext('finance-integrity');
    $sessionId = (string) Str::uuid7();

    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27',
        'name' => 'Academic Session 2026-27',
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
        academicSessionId: $sessionId,
    );

    $maker = $runtime['actor'];
    $input = [
        'operation' => 'stage',
        'name' => 'Grade Six Annual Fees',
        'code' => 'GRADE-6-ANNUAL',
        'currency' => 'pkr',
        'billing_frequency' => 'annual',
        'version' => 1,
        'lines' => [
            [
                'fee_code' => 'TUITION',
                'name' => 'Tuition Fee',
                'amount_minor' => 125000,
                'due_on' => '2026-08-15',
            ],
        ],
    ];

    $action = app(PublishFeePlan::class);
    $draft = $action->handle($maker, $input);

    expect($draft->status)->toBe('draft')
        ->and($draft->created_by)->toBe($maker->getKey())
        ->and($draft->published_by)->toBeNull();

    expect(fn (): FeePlan => $action->handle($maker, $input))
        ->toThrow(ValidationException::class, 'already staged or published');

    $checker = User::query()->create([
        'name' => 'Independent Finance Checker',
        'email' => 'finance-checker@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $checker->getKey(),
        'role_key' => 'finance_checker',
        'permissions' => json_encode(['finance.fee_plans.publish'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $publishInput = [...$input, 'operation' => 'publish'];

    expect(fn (): FeePlan => $action->handle($maker, $publishInput))
        ->toThrow(ValidationException::class, 'Maker-checker control requires a different fee-plan publisher.');

    $published = $action->handle($checker, $publishInput);

    expect($published->status)->toBe('published')
        ->and($published->created_by)->toBe($maker->getKey())
        ->and($published->published_by)->toBe($checker->getKey())
        ->and($published->published_at)->not->toBeNull();
});
