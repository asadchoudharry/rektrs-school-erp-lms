<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IssuePlatformInvoice
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @return array{invoice:object,replayed:bool}
     */
    public function handle(User $actor, string $subscriptionId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.billing.invoices.issue');

        return DB::transaction(function () use ($actor, $subscriptionId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $subscription = DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('id', $subscriptionId)
                ->lockForUpdate()
                ->first();
            abort_unless($subscription, 404);
            $tenant = DB::table('tenants')->where('id', $tenantId)->first();

            $normalizedLines = [];
            $subtotal = 0;
            $tax = 0;
            foreach ($input['lines'] as $line) {
                $net = (int) $line['quantity'] * (int) $line['unit_amount_minor'];
                $lineTax = (int) $line['tax_amount_minor'];
                if ($net <= 0 || $lineTax < 0) {
                    throw ValidationException::withMessages([
                        'lines' => 'Invoice line money must use positive integer minor units.',
                    ]);
                }
                $normalizedLines[] = [
                    ...$line,
                    'net_amount_minor' => $net,
                    'total_amount_minor' => $net + $lineTax,
                ];
                $subtotal += $net;
                $tax += $lineTax;
            }
            $total = $subtotal + $tax;
            $sourceChecksum = BillingEvidence::checksum([
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'currency' => $tenant->currency,
                'tax_profile_key' => $input['tax_profile_key'],
                'issued_at' => $input['issued_at'],
                'due_at' => $input['due_at'],
                'lines' => $normalizedLines,
            ]);
            $existing = DB::table('platform_invoices')
                ->where('tenant_id', $tenantId)
                ->where('invoice_key', $input['invoice_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->source_checksum !== $sourceChecksum) {
                    throw ValidationException::withMessages([
                        'invoice_key' => 'Invoice key was replayed with different line content.',
                    ]);
                }

                return ['invoice' => $existing, 'replayed' => true];
            }

            $invoiceId = (string) Str::uuid7();
            $invoiceNumber = 'PLT-'.now()->format('Ym').'-'.strtoupper(substr(hash('sha256', $input['invoice_key']), 0, 10));
            DB::table('platform_invoices')->insert([
                'id' => $invoiceId,
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'invoice_key' => $input['invoice_key'],
                'invoice_number' => $invoiceNumber,
                'document_type' => 'invoice',
                'status' => 'open',
                'currency' => $tenant->currency,
                'subtotal_minor' => $subtotal,
                'tax_minor' => $tax,
                'total_minor' => $total,
                'balance_minor' => $total,
                'tax_profile_key' => $input['tax_profile_key'],
                'source_checksum' => $sourceChecksum,
                'version' => 1,
                'issued_at' => $input['issued_at'],
                'due_at' => $input['due_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalizedLines as $line) {
                DB::table('platform_invoice_lines')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'platform_invoice_id' => $invoiceId,
                    'line_key' => $line['line_key'],
                    'line_type' => $line['line_type'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_amount_minor' => $line['unit_amount_minor'],
                    'net_amount_minor' => $line['net_amount_minor'],
                    'tax_amount_minor' => $line['tax_amount_minor'],
                    'total_amount_minor' => $line['total_amount_minor'],
                    'source_reference_hash' => $line['source_reference_hash'],
                    'service_period_starts_at' => $line['service_period_starts_at'],
                    'service_period_ends_at' => $line['service_period_ends_at'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->recordLedgerEntry($tenantId, $invoiceId, "{$input['invoice_key']}:receivable", 'accounts_receivable', 'debit', $total, $tenant->currency, $sourceChecksum);
            $this->recordLedgerEntry($tenantId, $invoiceId, "{$input['invoice_key']}:revenue", 'subscription_revenue', 'credit', $subtotal, $tenant->currency, $sourceChecksum);
            if ($tax > 0) {
                $this->recordLedgerEntry($tenantId, $invoiceId, "{$input['invoice_key']}:tax", 'tax_payable', 'credit', $tax, $tenant->currency, $sourceChecksum);
            }

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.billing.invoice.issued',
                'aggregate_type' => 'platform_invoice',
                'aggregate_id' => $invoiceId,
                'after' => [
                    'invoice_number' => $invoiceNumber,
                    'total_minor' => $total,
                    'currency' => $tenant->currency,
                    'source_checksum' => $sourceChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'invoice' => DB::table('platform_invoices')->where('id', $invoiceId)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function recordLedgerEntry(
        string $tenantId,
        string $invoiceId,
        string $entryKey,
        string $accountCode,
        string $direction,
        int $amountMinor,
        string $currency,
        string $evidenceChecksum,
    ): void {
        DB::table('platform_ledger_entries')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'platform_invoice_id' => $invoiceId,
            'entry_key' => $entryKey,
            'account_code' => $accountCode,
            'direction' => $direction,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'evidence_checksum' => $evidenceChecksum,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
