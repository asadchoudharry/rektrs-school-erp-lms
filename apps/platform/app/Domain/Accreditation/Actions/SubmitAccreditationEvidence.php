<?php

namespace App\Domain\Accreditation\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Accreditation\Models\AccreditationEvidenceEvent;
use App\Domain\Accreditation\Models\AccreditationEvidenceItem;
use App\Domain\Accreditation\Support\AccreditationCatalog;
use App\Domain\Accreditation\Support\AccreditationEvidenceDocuments;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SubmitAccreditationEvidence
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AccreditationEvidenceDocuments $documents,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: AccreditationEvidenceItem, replayed: bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('accreditation.evidence.submit');

        $tenantId = $this->tenantContext->tenantId();
        $institutionId = $this->tenantContext->institutionId();

        if ($institutionId === null) {
            throw ValidationException::withMessages([
                'institution' => 'An institution context is required for accreditation evidence.',
            ]);
        }

        if (! AccreditationCatalog::hasStandard($input['framework_code'], $input['standard_code'])) {
            throw ValidationException::withMessages([
                'standard_code' => 'Select a standard belonging to the selected framework.',
            ]);
        }

        $keyHash = hash('sha256', $input['idempotency_key']);
        $payload = [
            'framework_code' => $input['framework_code'],
            'standard_code' => $input['standard_code'],
            'title' => trim($input['title']),
            'summary' => isset($input['summary']) ? trim($input['summary']) : null,
            'document_artifact_id' => $input['document_artifact_id'],
        ];
        $payloadChecksum = hash(
            'sha256',
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $institutionId,
            $input,
            $payload,
            $payloadChecksum,
            $keyHash,
        ): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    'accreditation.evidence:'.$tenantId.':'.$keyHash,
                ]);
            }

            $existing = AccreditationEvidenceItem::query()
                ->where('idempotency_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->payload_checksum, $payloadChecksum)
                    || (string) $existing->institution_id !== $institutionId
                    || (string) $existing->submitted_by !== (string) $actor->getKey()) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This submission key was already used with different evidence details.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $document = $this->documents->findAvailable(
                $input['document_artifact_id'],
                $tenantId,
                $institutionId,
                lockForUpdate: true,
            );

            $item = AccreditationEvidenceItem::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $this->tenantContext->campusId(),
                'idempotency_key_hash' => $keyHash,
                'payload_checksum' => $payloadChecksum,
                'framework_code' => $payload['framework_code'],
                'standard_code' => $payload['standard_code'],
                'title' => $payload['title'],
                'summary' => $payload['summary'],
                'document_artifact_id' => $document->id,
                'document_checksum' => $document->content_checksum,
                'revision' => 1,
                'status' => 'submitted',
                'submitted_by' => $actor->getKey(),
                'submitted_at' => now(),
            ]);

            AccreditationEvidenceEvent::query()->create([
                'evidence_item_id' => $item->getKey(),
                'event_key_hash' => $keyHash,
                'event_checksum' => $payloadChecksum,
                'event_code' => 'evidence.submitted',
                'from_status' => null,
                'to_status' => 'submitted',
                'revision' => 1,
                'document_artifact_id' => $document->id,
                'document_checksum' => $document->content_checksum,
                'actor_id' => $actor->getKey(),
                'comment' => null,
                'occurred_at' => now(),
            ]);

            return ['data' => $item->refresh(), 'replayed' => false];
        }, attempts: 3);
    }
}
