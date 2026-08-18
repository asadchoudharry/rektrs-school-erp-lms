<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Contracts\PaymentGatewayVerifier;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\PaymentGatewayEvent;
use App\Domain\Finance\Support\InvoiceRequestFingerprint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProcessPaymentGatewayEvent
{
    public function __construct(private readonly InvoiceRequestFingerprint $fingerprint) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{event:PaymentGatewayEvent,replayed:bool}
     */
    public function handle(
        User $systemActor,
        string $provider,
        array $payload,
        string $signature,
        PaymentGatewayVerifier $verifier,
    ): array {
        if ($provider === '' || mb_strlen($provider) > 48) {
            throw ValidationException::withMessages(['provider' => 'A bounded gateway provider code is required.']);
        }
        if (! $verifier->verify($provider, $payload, $signature)) {
            throw ValidationException::withMessages(['signature' => 'Gateway signature verification failed.']);
        }

        /** @var array<string, mixed> $normalized */
        $normalized = $verifier->normalize($provider, $payload);
        $context = app(TenantContext::class);
        $eventId = (string) ($normalized['event_id'] ?? '');
        if ($eventId === '' || mb_strlen($eventId) > 160) {
            throw ValidationException::withMessages(['event_id' => 'A bounded provider event identity is required.']);
        }
        $eventType = $normalized['event_type'] ?? null;
        $status = $normalized['status'] ?? null;
        if (! is_string($eventType) || $eventType === '' || mb_strlen($eventType) > 120) {
            throw ValidationException::withMessages(['event_type' => 'A bounded normalized event type is required.']);
        }
        if (! is_string($status) || $status === '' || mb_strlen($status) > 24) {
            throw ValidationException::withMessages(['status' => 'A bounded normalized event status is required.']);
        }
        $payloadHash = $this->fingerprint->hash($payload);

        return DB::transaction(function () use (
            $context,
            $eventId,
            $eventType,
            $normalized,
            $payloadHash,
            $provider,
            $signature,
            $status,
            $systemActor,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["finance-gateway:{$provider}:{$eventId}"],
            );
            $event = PaymentGatewayEvent::query()
                ->where('provider', $provider)
                ->where('provider_event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($event) {
                if (! hash_equals((string) $event->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'event_id' => 'Gateway event replay payload does not match the original event.',
                    ]);
                }

                return ['event' => $event, 'replayed' => true];
            }

            $event = PaymentGatewayEvent::query()->create([
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'event_type' => $eventType,
                'signature_hash' => hash('sha256', $signature),
                'payload_hash' => $payloadHash,
                'normalized_payload' => $normalized,
                'status' => 'verified',
                'received_at' => now(),
            ]);

            if ($status === 'paid') {
                foreach (['family_account_id', 'provider_reference', 'currency', 'amount_minor'] as $field) {
                    if (! array_key_exists($field, $normalized)) {
                        throw ValidationException::withMessages([
                            'payload' => "Paid gateway events require normalized {$field} evidence.",
                        ]);
                    }
                }
                if (
                    ! is_string($normalized['family_account_id'])
                    || ! is_string($normalized['provider_reference'])
                    || $normalized['provider_reference'] === ''
                    || mb_strlen($normalized['provider_reference']) > 160
                    || ! is_string($normalized['currency'])
                    || strlen($normalized['currency']) !== 3
                    || ! is_int($normalized['amount_minor'])
                    || $normalized['amount_minor'] <= 0
                    || ! is_array($normalized['allocations'] ?? [])
                ) {
                    throw ValidationException::withMessages([
                        'payload' => 'Paid gateway evidence has invalid account, reference, currency, amount or allocations.',
                    ]);
                }
                $institutionId = $context->institutionId()
                    ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
                $sequenceId = DB::table('tenant_number_sequences')
                    ->where('tenant_id', $context->tenantId())
                    ->where('sequence_code', 'FINANCE_RECEIPT')
                    ->where('scope_type', 'institution')
                    ->where('scope_id', $institutionId)
                    ->where('status', 'active')
                    ->value('id');
                if (! is_string($sequenceId)) {
                    throw ValidationException::withMessages([
                        'number_sequence_id' => 'An active institution receipt-number sequence is required.',
                    ]);
                }
                $receivedAt = now();
                $account = FamilyAccount::query()->findOrFail((string) $normalized['family_account_id']);
                app(RecordFamilyPayment::class)->handle(
                    actor: $systemActor,
                    account: $account,
                    input: [
                        'number_sequence_id' => $sequenceId,
                        'period_key' => $receivedAt->format('Y'),
                        'provider' => $provider,
                        'provider_reference' => $normalized['provider_reference'],
                        'channel' => 'gateway',
                        'currency' => $normalized['currency'],
                        'amount_minor' => $normalized['amount_minor'],
                        'allocations' => $normalized['allocations'] ?? [],
                        'received_at' => $receivedAt,
                    ],
                    idempotencyKey: 'gateway:'.hash('sha256', "{$provider}|{$eventId}"),
                );
                $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            }

            DB::table('finance_outbox')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $context->tenantId(),
                'event_type' => 'finance.gateway_event.processed',
                'aggregate_type' => 'payment_gateway_event',
                'aggregate_id' => $event->getKey(),
                'payload' => json_encode([
                    'provider' => $provider,
                    'event_type' => $event->event_type,
                    'status' => $event->status,
                ], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['event' => $event->refresh(), 'replayed' => false];
        }, attempts: 5);
    }
}
