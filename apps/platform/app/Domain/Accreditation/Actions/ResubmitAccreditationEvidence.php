<?php

namespace App\Domain\Accreditation\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Accreditation\Models\AccreditationEvidenceEvent;
use App\Domain\Accreditation\Models\AccreditationEvidenceItem;
use App\Domain\Accreditation\Support\AccreditationEvidenceDocuments;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ResubmitAccreditationEvidence
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AccreditationEvidenceDocuments $documents,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: AccreditationEvidenceItem, replayed: bool}
     */
    public function handle(User $actor, string $evidenceId, array $input): array
    {
        Gate::forUser($actor)->authorize('accreditation.evidence.submit');

        $tenantId = $this->tenantContext->tenantId();
        $institutionId = $this->tenantContext->institutionId();

        if ($institutionId === null) {
            throw ValidationException::withMessages([
                'institution' => 'An institution context is required for accreditation evidence.',
            ]);
        }

        return DB::transaction(function () use ($actor, $evidenceId, $input, $tenantId, $institutionId): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    'accreditation.evidence:'.$tenantId.':'.hash('sha256', $input['idempotency_key']),
                ]);
            }

            $item = AccreditationEvidenceItem::query()
                ->whereKey($evidenceId)
                ->where('institution_id', $institutionId)
                ->when($this->tenantContext->campusId() !== null, function ($builder): void {
                    $builder->where(function ($scope): void {
                        $scope->whereNull('campus_id')->orWhere('campus_id', $this->tenantContext->campusId());
                    });
                })
                ->lockForUpdate()
                ->firstOrFail();

            $keyHash = hash('sha256', $input['idempotency_key']);
            $existingEvent = AccreditationEvidenceEvent::query()
                ->where('event_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existingEvent !== null) {
                $replayChecksum = hash('sha256', json_encode([
                    'evidence_id' => $item->getKey(),
                    'document_artifact_id' => $input['document_artifact_id'],
                    'revision' => $existingEvent->revision,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

                if ((string) $existingEvent->evidence_item_id !== (string) $item->getKey()
                    || (string) $existingEvent->actor_id !== (string) $actor->getKey()
                    || $existingEvent->event_code !== 'evidence.resubmitted'
                    || ! hash_equals($existingEvent->event_checksum, $replayChecksum)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This resubmission key was already used with different evidence.',
                    ]);
                }

                return ['data' => $item->refresh(), 'replayed' => true];
            }

            $nextRevision = $item->revision + 1;
            $eventChecksum = hash('sha256', json_encode([
                'evidence_id' => $item->getKey(),
                'document_artifact_id' => $input['document_artifact_id'],
                'revision' => $nextRevision,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            if ($item->status !== 'revision_required') {
                throw ValidationException::withMessages([
                    'evidence' => 'Only evidence returned for revision can be resubmitted.',
                ]);
            }

            if ((string) $item->submitted_by !== (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'evidence' => 'Only the original submitter can resubmit this evidence.',
                ]);
            }

            if ((string) $item->document_artifact_id === (string) $input['document_artifact_id']) {
                throw ValidationException::withMessages([
                    'document_artifact_id' => 'Select a new released document for the revised evidence.',
                ]);
            }

            $document = $this->documents->findAvailable(
                $input['document_artifact_id'],
                $tenantId,
                $institutionId,
                lockForUpdate: true,
            );

            $fromStatus = $item->status;
            $item->forceFill([
                'document_artifact_id' => $document->id,
                'document_checksum' => $document->content_checksum,
                'revision' => $nextRevision,
                'status' => 'submitted',
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_code' => null,
                'review_comment' => null,
            ])->save();

            AccreditationEvidenceEvent::query()->create([
                'evidence_item_id' => $item->getKey(),
                'event_key_hash' => $keyHash,
                'event_checksum' => $eventChecksum,
                'event_code' => 'evidence.resubmitted',
                'from_status' => $fromStatus,
                'to_status' => 'submitted',
                'revision' => $nextRevision,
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
