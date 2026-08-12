<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformBilling\Contracts\PlatformBillingGatewayVerifier;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProcessPlatformBillingGatewayEvent
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @return array{event:object,replayed:bool}
     */
    public function handle(
        User $actor,
        array $input,
        string $signature,
        PlatformBillingGatewayVerifier $verifier,
    ): array {
        Gate::forUser($actor)->authorize('platform.billing.gateway.process');

        return DB::transaction(function () use ($actor, $input, $signature, $verifier): array {
            $tenantId = $this->tenantContext->tenantId();
            $eventIdHash = hash('sha256', $input['provider_event_id']);
            $existing = DB::table('platform_gateway_events')
                ->where('provider', $input['provider'])
                ->where('provider_event_id_hash', $eventIdHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->payload_checksum !== $input['payload_checksum']
                    || $existing->platform_invoice_id !== $input['platform_invoice_id']
                ) {
                    throw ValidationException::withMessages([
                        'provider_event_id' => 'Gateway event identity was replayed with different evidence.',
                    ]);
                }

                return ['event' => $existing, 'replayed' => true];
            }

            if (! $verifier->verify(
                provider: $input['provider'],
                signature: $signature,
                payloadChecksum: $input['payload_checksum'],
                signatureEvidenceChecksum: $input['signature_evidence_checksum'],
            )) {
                throw ValidationException::withMessages([
                    'signature' => 'Gateway signature evidence could not be verified.',
                ]);
            }

            $invoice = DB::table('platform_invoices')
                ->where('tenant_id', $tenantId)
                ->where('id', $input['platform_invoice_id'])
                ->lockForUpdate()
                ->first();
            abort_unless($invoice, 404);
            if ($invoice->currency !== strtoupper($input['currency'])) {
                throw ValidationException::withMessages([
                    'currency' => 'Gateway event currency does not match the platform invoice.',
                ]);
            }
            if ((int) $input['amount_minor'] <= 0 || (int) $input['amount_minor'] > (int) $invoice->balance_minor) {
                throw ValidationException::withMessages([
                    'amount_minor' => 'Gateway settlement must be positive and cannot exceed the invoice balance.',
                ]);
            }

            $eventId = (string) Str::uuid7();
            $amount = (int) $input['amount_minor'];
            $newBalance = (int) $invoice->balance_minor - $amount;
            $eventEvidence = BillingEvidence::checksum([
                'provider' => $input['provider'],
                'provider_event_id_hash' => $eventIdHash,
                'platform_invoice_id' => $invoice->id,
                'amount_minor' => $amount,
                'currency' => $invoice->currency,
                'payload_checksum' => $input['payload_checksum'],
                'signature_evidence_checksum' => $input['signature_evidence_checksum'],
            ]);

            DB::table('platform_gateway_events')->insert([
                'id' => $eventId,
                'tenant_id' => $tenantId,
                'platform_invoice_id' => $invoice->id,
                'provider' => $input['provider'],
                'provider_event_id_hash' => $eventIdHash,
                'event_type' => $input['event_type'],
                'signature_evidence_checksum' => $input['signature_evidence_checksum'],
                'payload_checksum' => $input['payload_checksum'],
                'currency' => $invoice->currency,
                'amount_minor' => $amount,
                'status' => 'processed',
                'received_at' => $input['received_at'],
                'processed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([
                ['cash_at_gateway', 'debit'],
                ['accounts_receivable', 'credit'],
            ] as [$accountCode, $direction]) {
                DB::table('platform_ledger_entries')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'platform_invoice_id' => $invoice->id,
                    'entry_key' => "gateway:{$eventIdHash}:{$direction}",
                    'account_code' => $accountCode,
                    'direction' => $direction,
                    'amount_minor' => $amount,
                    'currency' => $invoice->currency,
                    'evidence_checksum' => $eventEvidence,
                    'occurred_at' => now(),
                    'created_at' => now(),
                ]);
            }

            DB::table('platform_invoices')->where('id', $invoice->id)->update([
                'balance_minor' => $newBalance,
                'status' => $newBalance === 0 ? 'paid' : 'partially_paid',
                'settled_at' => $newBalance === 0 ? now() : null,
                'version' => (int) $invoice->version + 1,
                'updated_at' => now(),
            ]);
            if ($newBalance === 0) {
                DB::table('platform_dunning_cases')
                    ->where('tenant_id', $tenantId)
                    ->where('platform_invoice_id', $invoice->id)
                    ->whereIn('status', ['open', 'grace'])
                    ->update([
                        'status' => 'resolved',
                        'next_action' => 'none',
                        'resolved_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.billing.gateway_event.processed',
                'aggregate_type' => 'platform_gateway_event',
                'aggregate_id' => $eventId,
                'after' => [
                    'provider_event_id_hash' => $eventIdHash,
                    'amount_minor' => $amount,
                    'invoice_balance_minor' => $newBalance,
                    'evidence_checksum' => $eventEvidence,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'event' => DB::table('platform_gateway_events')->where('id', $eventId)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
