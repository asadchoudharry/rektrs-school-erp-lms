<?php

namespace App\Domain\Communication\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Contracts\SendqonReceiptVerifier;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Models\CommunicationDeliveryReceipt;
use App\Domain\Communication\Providers\SendqonSmsProfile;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Support\InvoiceRequestFingerprint;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReconcileSendqonDeliveryReceipt
{
    public function __construct(private readonly InvoiceRequestFingerprint $fingerprint) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{receipt:CommunicationDeliveryReceipt,replayed:bool,applied:bool}
     */
    public function handle(
        User $systemActor,
        string $provider,
        array $payload,
        string $signature,
        SendqonReceiptVerifier $verifier,
    ): array {
        if ($provider !== SendqonSmsProfile::CODE) {
            throw ValidationException::withMessages(['provider' => 'Unsupported delivery receipt provider.']);
        }
        if (! $verifier->verify($provider, $payload, $signature)) {
            throw ValidationException::withMessages(['signature' => 'Sendqon receipt signature verification failed.']);
        }

        /** @var array<string, mixed> $normalized */
        $normalized = $verifier->normalize($provider, $payload);
        $context = app(TenantContext::class);
        $eventId = (string) ($normalized['event_id'] ?? '');
        if ($eventId === '' || mb_strlen($eventId) > 160) {
            throw ValidationException::withMessages(['event_id' => 'A bounded provider event identity is required.']);
        }
        $status = $normalized['status'] ?? null;
        if (! is_string($status) || ! in_array($status, ['delivered', 'failed', 'pending'], true)) {
            throw ValidationException::withMessages(['status' => 'A Sendqon receipt status is required.']);
        }
        $messageId = (string) ($normalized['message_id'] ?? '');
        if ($messageId === '' || mb_strlen($messageId) > 160) {
            throw ValidationException::withMessages(['message_id' => 'A bounded provider message identity is required.']);
        }
        $failureCode = $normalized['failure_code'] ?? null;
        if ($failureCode !== null && (! is_string($failureCode) || $failureCode === '' || mb_strlen($failureCode) > 80)) {
            throw ValidationException::withMessages(['failure_code' => 'A bounded failure code is required.']);
        }
        $occurredAt = $normalized['occurred_at'] ?? null;
        if ($occurredAt !== null && (! is_string($occurredAt) || strtotime($occurredAt) === false)) {
            throw ValidationException::withMessages(['occurred_at' => 'A valid receipt timestamp is required.']);
        }
        $payloadHash = $this->fingerprint->hash($payload);
        $messageHash = hash('sha256', $messageId);

        return DB::transaction(function () use (
            $context,
            $eventId,
            $failureCode,
            $messageHash,
            $occurredAt,
            $payloadHash,
            $provider,
            $signature,
            $status,
            $systemActor,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["communication-receipt:{$provider}:{$eventId}"],
            );

            // Fail closed: a receipt for a message this tenant never sent is rejected
            // before any durable record is created.
            $delivery = CommunicationDelivery::query()->where('channel', 'sms')
                ->where('provider_message_id_hash', $messageHash)
                ->lockForUpdate()->first();
            if ($delivery === null) {
                throw ValidationException::withMessages(['message_id' => 'No sent message matches the receipt.']);
            }

            $receipt = CommunicationDeliveryReceipt::query()
                ->where('provider', $provider)
                ->where('provider_event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($receipt) {
                if (! hash_equals((string) $receipt->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'event_id' => 'Receipt replay payload does not match the original receipt.',
                    ]);
                }

                return ['receipt' => $receipt, 'replayed' => true, 'applied' => false];
            }

            $receipt = CommunicationDeliveryReceipt::query()->create([
                'communication_delivery_id' => $delivery->getKey(),
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'provider_message_id_hash' => $messageHash,
                'status' => $status,
                'failure_code' => $status === 'failed' ? $failureCode : null,
                'payload_hash' => $payloadHash,
                'signature_hash' => hash('sha256', $signature),
                'received_at' => now(),
                'processed_at' => now(),
            ]);

            // Only in-flight deliveries move. A receipt for an already terminal
            // delivery is recorded but never regresses it; a receipt for a
            // never-sent delivery cannot reach this point (see the lookup above).
            $applied = false;
            if (in_array($delivery->status, ['sending', 'provider_accepted', 'unknown'], true)) {
                if ($status === 'delivered') {
                    $delivery->update([
                        'status' => 'delivered',
                        'delivered_at' => $occurredAt !== null ? Carbon::parse($occurredAt) : now(),
                        'failure_code' => null,
                    ]);
                    $applied = true;
                } elseif ($status === 'failed') {
                    $delivery->update([
                        'status' => 'failed',
                        'failure_code' => $failureCode ?? 'sendqon_delivery_failed',
                    ]);
                    $applied = true;
                }
            }

            if ($applied) {
                CommunicationDeliveryAttempt::query()
                    ->where('communication_delivery_id', $delivery->getKey())
                    ->where('provider', $provider)
                    ->where('provider_message_id_hash', $messageHash)
                    ->orderByDesc('attempt_number')
                    ->lockForUpdate()->first()?->update([
                        'status' => $status,
                        'failure_code' => $status === 'failed' ? ($failureCode ?? 'sendqon_delivery_failed') : null,
                    ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $systemActor->getKey(),
                'action' => 'communications.delivery_receipt.'.$status,
                'aggregate_type' => 'communication_delivery',
                'aggregate_id' => $delivery->getKey(),
                'after' => ['channel' => 'sms', 'status' => $delivery->status],
                'metadata' => [
                    'provider' => $provider,
                    'provider_event_id' => $eventId,
                    'provider_message_id_hash' => $messageHash,
                    'applied' => $applied,
                ],
                'occurred_at' => now(),
            ]);

            return ['receipt' => $receipt, 'replayed' => false, 'applied' => $applied];
        }, attempts: 3);
    }
}
