<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Configuration\Support\TenantNumberAllocator;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FinanceDocument;
use App\Domain\Finance\Models\FinanceLedgerEntry;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Finance\Models\FinancePaymentAllocation;
use App\Domain\Finance\Support\InvoiceRequestFingerprint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordFamilyPayment
{
    public function __construct(
        private readonly InvoiceRequestFingerprint $fingerprint,
        private readonly TenantNumberAllocator $numberAllocator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{payment:FinancePayment,replayed:bool}
     */
    public function handle(User $actor, FamilyAccount $account, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('finance.payments.collect');
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.',
            ]);
        }
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $tenantId = $context->tenantId();
        $scope = "finance.payment.collect.{$tenantId}";
        $legacyKeyHash = hash('sha256', $idempotencyKey);
        $requestKeyHash = hash(
            'sha256',
            implode('|', ['finance.payment.collect', $tenantId, (string) $account->getKey(), $idempotencyKey]),
        );
        $requestFingerprint = $this->fingerprint->hash($input);

        return DB::transaction(function () use (
            $account,
            $actor,
            $context,
            $input,
            $institutionId,
            $legacyKeyHash,
            $requestFingerprint,
            $requestKeyHash,
            $scope,
            $tenantId,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["finance-payment:{$requestKeyHash}"],
            );

            $existing = FinancePayment::query()
                ->where('family_account_id', $account->getKey())
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_fingerprint, $requestFingerprint)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Payment replay payload does not match the original request.',
                    ]);
                }

                return [
                    'payment' => $existing->load('allocations'),
                    'replayed' => true,
                ];
            }

            $legacyKey = DB::table('idempotency_keys')
                ->where('scope', $scope)
                ->where('key_hash', $legacyKeyHash)
                ->lockForUpdate()
                ->first();
            if ($legacyKey?->resource_id) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'This legacy payment key cannot be safely replayed; confirm the original and use a new key.',
                ]);
            }

            $lockedAccount = FamilyAccount::query()
                ->whereKey($account->getKey())
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($lockedAccount === null) {
                throw ValidationException::withMessages([
                    'account' => 'An active family account is required in the current institution.',
                ]);
            }
            $amount = (int) $input['amount_minor'];
            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount_minor' => 'Payment amount must be a positive integer in minor units.',
                ]);
            }
            $currency = strtoupper((string) $input['currency']);
            if ($lockedAccount->currency !== $currency) {
                throw ValidationException::withMessages(['currency' => 'Payment currency must match the family account.']);
            }

            $allocations = $input['allocations'] ?? [];
            usort(
                $allocations,
                fn (array $left, array $right): int => strcmp(
                    (string) $left['finance_document_id'],
                    (string) $right['finance_document_id'],
                ),
            );
            $allocationTotal = 0;
            $seenDocuments = [];
            /** @var list<array{document:FinanceDocument,amount_minor:int}> $lockedAllocations */
            $lockedAllocations = [];
            foreach ($allocations as $allocation) {
                $documentId = (string) $allocation['finance_document_id'];
                if (isset($seenDocuments[$documentId])) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Each invoice may be allocated only once per payment.',
                    ]);
                }
                $seenDocuments[$documentId] = true;

                $allocated = (int) $allocation['amount_minor'];
                if ($allocated <= 0 || $allocationTotal > PHP_INT_MAX - $allocated) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Payment allocations are invalid or exceed integer capacity.',
                    ]);
                }
                $allocationTotal += $allocated;

                $document = FinanceDocument::query()
                    ->where('family_account_id', $lockedAccount->getKey())
                    ->where('currency', $currency)
                    ->lockForUpdate()
                    ->find($documentId);
                if ($document === null || $allocated > $document->open_minor) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Allocation exceeds open balance or is outside the active account and currency scope.',
                    ]);
                }
                $lockedAllocations[] = ['document' => $document, 'amount_minor' => $allocated];
            }
            if ($allocationTotal > $amount) {
                throw ValidationException::withMessages([
                    'allocations' => 'Allocations cannot exceed the positive payment amount.',
                ]);
            }

            $paymentId = (string) Str::uuid7();
            $numberAllocation = $this->numberAllocator->allocate(
                tenantId: $tenantId,
                sequenceCode: 'FINANCE_RECEIPT',
                scopeType: 'institution',
                scopeId: $institutionId,
                aggregateId: $paymentId,
                requestKeyHash: $requestKeyHash,
                sequenceId: (string) $input['number_sequence_id'],
                periodKey: (string) $input['period_key'],
                label: 'institution receipt',
            );

            $payment = FinancePayment::query()->create([
                'id' => $paymentId,
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'family_account_id' => $lockedAccount->getKey(),
                'number_allocation_id' => $numberAllocation['id'],
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $requestFingerprint,
                'receipt_number' => $numberAllocation['rendered_number'],
                'provider' => $input['provider'],
                'provider_reference' => $input['provider_reference'] ?? null,
                'channel' => $input['channel'],
                'currency' => $currency,
                'amount_minor' => $amount,
                'unallocated_minor' => $amount - $allocationTotal,
                'status' => 'posted',
                'received_at' => $input['received_at'] ?? now(),
                'received_by' => $actor->getKey(),
            ]);

            foreach ($lockedAllocations as $allocation) {
                /** @var FinanceDocument $document */
                $document = $allocation['document'];
                $allocated = $allocation['amount_minor'];
                FinancePaymentAllocation::query()->create([
                    'finance_payment_id' => $payment->getKey(),
                    'finance_document_id' => $document->getKey(),
                    'amount_minor' => $allocated,
                ]);
                $document->decrement('open_minor', $allocated);
                $document->refresh();
                if ($document->open_minor === 0) {
                    $document->forceFill(['status' => 'paid'])->save();
                } elseif ($document->open_minor < $document->total_minor) {
                    $document->forceFill(['status' => 'partially_paid'])->save();
                }
            }

            FinanceLedgerEntry::query()->create([
                'family_account_id' => $lockedAccount->getKey(),
                'entry_number' => "{$payment->receipt_number}-PAYMENT",
                'entry_type' => 'payment',
                'debit_minor' => 0,
                'credit_minor' => $amount,
                'currency' => $payment->currency,
                'reference_type' => FinancePayment::class,
                'reference_id' => $payment->getKey(),
                'description' => "Payment {$payment->receipt_number}",
                'posted_at' => now(),
                'posted_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.payment.posted',
                'aggregate_type' => 'finance_payment',
                'aggregate_id' => $payment->getKey(),
                'after' => [
                    'amount_minor' => $amount,
                    'allocated_minor' => $allocationTotal,
                    'currency' => $payment->currency,
                ],
                'metadata' => [
                    'number_allocation_id' => $numberAllocation['id'],
                    'request_key_hash' => $requestKeyHash,
                    'request_fingerprint' => $requestFingerprint,
                ],
            ]);

            DB::table('idempotency_keys')->insert([
                'id' => (string) Str::uuid7(),
                'scope' => $scope,
                'key_hash' => $legacyKeyHash,
                'resource_type' => FinancePayment::class,
                'resource_id' => $payment->getKey(),
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return ['payment' => $payment->load('allocations'), 'replayed' => false];
        }, attempts: 5);
    }
}
