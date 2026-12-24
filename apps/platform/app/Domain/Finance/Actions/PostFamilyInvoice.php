<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Configuration\Support\TenantNumberAllocator;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeePlanLine;
use App\Domain\Finance\Models\FinanceDocument;
use App\Domain\Finance\Models\FinanceDocumentLine;
use App\Domain\Finance\Models\FinanceLedgerEntry;
use App\Domain\Finance\Support\InvoiceLineCalculator;
use App\Domain\Finance\Support\InvoiceRequestFingerprint;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class PostFamilyInvoice
{
    public function __construct(
        private readonly InvoiceLineCalculator $calculator,
        private readonly InvoiceRequestFingerprint $fingerprint,
        private readonly TenantNumberAllocator $numberAllocator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{document:FinanceDocument,replayed:bool}
     */
    public function handle(User $actor, FamilyAccount $account, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('finance.invoices.post');
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.',
            ]);
        }
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $tenantId = $context->tenantId();
        $requestKeyHash = hash(
            'sha256',
            implode('|', ['finance.invoice.post', $tenantId, (string) $account->getKey(), $idempotencyKey]),
        );
        $requestFingerprint = $this->fingerprint->hash($input);

        return DB::transaction(function () use (
            $account,
            $actor,
            $context,
            $input,
            $institutionId,
            $requestFingerprint,
            $requestKeyHash,
            $tenantId,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["finance-invoice:{$requestKeyHash}"],
            );

            $existing = FinanceDocument::query()
                ->where('family_account_id', $account->getKey())
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_fingerprint, $requestFingerprint)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Invoice replay payload does not match the original request.',
                    ]);
                }

                return ['document' => $existing->load('lines'), 'replayed' => true];
            }

            $currency = strtoupper((string) $input['currency']);
            $lockedAccount = FamilyAccount::query()
                ->whereKey($account->getKey())
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->first();
            if ($lockedAccount === null) {
                throw ValidationException::withMessages([
                    'references' => 'Invoice references are unavailable in the active tenant and institution.',
                ]);
            }
            $this->lockScopedReferences(
                tenantId: $context->tenantId(),
                institutionId: $institutionId,
                currency: $currency,
                account: $lockedAccount,
                input: $input,
            );
            try {
                $calculation = $this->calculator->calculate($input['lines']);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['lines' => $exception->getMessage()]);
            }
            $subtotal = $calculation['subtotal_minor'];
            $discount = $calculation['discount_minor'];
            $tax = $calculation['tax_minor'];
            $total = $calculation['total_minor'];

            if ($total <= 0 || $lockedAccount->currency !== $currency) {
                throw ValidationException::withMessages([
                    'total' => 'Invoice total must be positive and match the family-account currency.',
                ]);
            }

            $documentId = (string) Str::uuid7();
            $numberAllocation = $this->numberAllocator->allocate(
                tenantId: $tenantId,
                sequenceCode: 'FINANCE_INVOICE',
                scopeType: 'institution',
                scopeId: $institutionId,
                aggregateId: $documentId,
                requestKeyHash: $requestKeyHash,
                sequenceId: (string) $input['number_sequence_id'],
                periodKey: (string) $input['period_key'],
                label: 'institution invoice',
            );

            $document = FinanceDocument::query()->create([
                'id' => $documentId,
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'family_account_id' => $lockedAccount->getKey(),
                'number_allocation_id' => $numberAllocation['id'],
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $requestFingerprint,
                'student_id' => $input['student_id'] ?? null,
                'admission_application_id' => $input['admission_application_id'] ?? null,
                'document_number' => $numberAllocation['rendered_number'],
                'document_type' => 'invoice',
                'currency' => $currency,
                'subtotal_minor' => $subtotal,
                'discount_minor' => $discount,
                'tax_minor' => $tax,
                'total_minor' => $total,
                'open_minor' => $total,
                'status' => 'open',
                'issued_on' => $input['issued_on'],
                'due_on' => $input['due_on'],
            ]);

            foreach ($calculation['lines'] as $line) {
                FinanceDocumentLine::query()->create([
                    'finance_document_id' => $document->getKey(),
                    'fee_plan_line_id' => $line['fee_plan_line_id'] ?? null,
                    'line_code' => $line['line_code'],
                    'description' => $line['description'],
                    'quantity_scaled' => $line['quantity_scaled'] ?? 100,
                    'unit_amount_minor' => $line['unit_amount_minor'],
                    'discount_minor' => $line['discount_minor'] ?? 0,
                    'tax_minor' => $line['tax_minor'] ?? 0,
                    'line_total_minor' => $line['line_total_minor'],
                ]);
            }

            FinanceLedgerEntry::query()->create([
                'family_account_id' => $lockedAccount->getKey(),
                'finance_document_id' => $document->getKey(),
                'entry_number' => "{$document->document_number}-CHARGE",
                'entry_type' => 'charge',
                'debit_minor' => $total,
                'credit_minor' => 0,
                'currency' => $document->currency,
                'reference_type' => FinanceDocument::class,
                'reference_id' => $document->getKey(),
                'description' => "Invoice {$document->document_number}",
                'posted_at' => now(),
                'posted_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.invoice.posted',
                'aggregate_type' => 'finance_document',
                'aggregate_id' => $document->getKey(),
                'after' => ['total_minor' => $total, 'currency' => $document->currency],
                'metadata' => [
                    'ledger_entry_type' => 'charge',
                    'number_allocation_id' => $numberAllocation['id'],
                    'request_key_hash' => $requestKeyHash,
                    'request_fingerprint' => $requestFingerprint,
                ],
            ]);

            return ['document' => $document->load('lines'), 'replayed' => false];
        }, attempts: 5);
    }

    /** @param array<string, mixed> $input */
    private function lockScopedReferences(
        string $tenantId,
        string $institutionId,
        string $currency,
        FamilyAccount $account,
        array $input,
    ): void {
        $studentId = $input['student_id'] ?? null;
        if (is_string($studentId)) {
            $student = Student::query()
                ->whereKey($studentId)
                ->where('institution_id', $institutionId)
                ->when(
                    $account->household_id !== null,
                    fn ($query) => $query->where('household_id', $account->household_id),
                )
                ->lockForUpdate()
                ->first(['id']);
            if ($student === null) {
                $this->rejectForeignReference();
            }
        }

        $applicationId = $input['admission_application_id'] ?? null;
        if (is_string($applicationId)) {
            $application = AdmissionApplication::query()
                ->whereKey($applicationId)
                ->where('institution_id', $institutionId)
                ->whereNotNull('household_id')
                ->where('household_id', $account->household_id)
                ->lockForUpdate()
                ->first(['id']);
            if ($application === null) {
                $this->rejectForeignReference();
            }
        }

        $feePlanLineIds = [];
        foreach ($input['lines'] as $line) {
            if (is_array($line) && isset($line['fee_plan_line_id']) && is_string($line['fee_plan_line_id'])) {
                $feePlanLineIds[$line['fee_plan_line_id']] = true;
            }
        }
        if ($feePlanLineIds === []) {
            return;
        }

        $matched = FeePlanLine::query()
            ->join('fee_plans', function ($join): void {
                $join->on('fee_plans.id', '=', 'fee_plan_lines.fee_plan_id')
                    ->on('fee_plans.tenant_id', '=', 'fee_plan_lines.tenant_id');
            })
            ->where('fee_plan_lines.tenant_id', $tenantId)
            ->where('fee_plans.tenant_id', $tenantId)
            ->where('fee_plans.institution_id', $institutionId)
            ->where('fee_plans.status', 'published')
            ->where('fee_plans.currency', $currency)
            ->whereIn('fee_plan_lines.id', array_keys($feePlanLineIds))
            ->lockForUpdate()
            ->get(['fee_plan_lines.id']);

        if ($matched->count() !== count($feePlanLineIds)) {
            $this->rejectForeignReference();
        }
    }

    private function rejectForeignReference(): never
    {
        throw ValidationException::withMessages([
            'references' => 'Invoice references are unavailable in the active tenant and institution.',
        ]);
    }
}
