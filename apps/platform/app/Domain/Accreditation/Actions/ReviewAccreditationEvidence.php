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

final class ReviewAccreditationEvidence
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
        Gate::forUser($actor)->authorize('accreditation.evidence.review');

        $institutionId = $this->tenantContext->institutionId();
        if ($institutionId === null) {
            throw ValidationException::withMessages([
                'institution' => 'An institution context is required for accreditation evidence.',
            ]);
        }

        return DB::transaction(function () use ($actor, $evidenceId, $institutionId, $input): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    'accreditation.evidence:'.$this->tenantContext->tenantId().':'.hash('sha256', $input['idempotency_key']),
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
            $comment = isset($input['comment']) ? trim($input['comment']) : null;
            $eventChecksum = hash('sha256', json_encode([
                'evidence_id' => $item->getKey(),
                'decision' => $input['decision'],
                'comment' => $comment,
                'revision' => $item->revision,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $existingEvent = AccreditationEvidenceEvent::query()
                ->where('event_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existingEvent !== null) {
                if ((string) $existingEvent->evidence_item_id !== (string) $item->getKey()
                    || $existingEvent->event_code !== 'evidence.reviewed'
                    || (string) $existingEvent->actor_id !== (string) $actor->getKey()
                    || ! hash_equals($existingEvent->event_checksum, $eventChecksum)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This review key was already used for a different evidence decision.',
                    ]);
                }

                return ['data' => $item->refresh(), 'replayed' => true];
            }

            if ($item->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'decision' => 'Only submitted evidence can be reviewed. Resubmission is required after a revision request.',
                ]);
            }

            if ((string) $item->submitted_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'decision' => 'The submitter cannot review their own accreditation evidence.',
                ]);
            }

            $document = $this->documents->findAvailable(
                $item->document_artifact_id,
                $this->tenantContext->tenantId(),
                $institutionId,
                lockForUpdate: true,
            );
            if (! hash_equals($document->content_checksum, $item->document_checksum)) {
                throw ValidationException::withMessages([
                    'document_artifact_id' => 'Evidence document content no longer matches the reviewed submission.',
                ]);
            }

            $fromStatus = $item->status;
            $item->forceFill([
                'status' => $input['decision'],
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
                'review_code' => $input['decision'],
                'review_comment' => $comment,
            ])->save();

            AccreditationEvidenceEvent::query()->create([
                'evidence_item_id' => $item->getKey(),
                'event_key_hash' => $keyHash,
                'event_checksum' => $eventChecksum,
                'event_code' => 'evidence.reviewed',
                'from_status' => $fromStatus,
                'to_status' => $input['decision'],
                'revision' => $item->revision,
                'document_artifact_id' => $item->document_artifact_id,
                'document_checksum' => $item->document_checksum,
                'actor_id' => $actor->getKey(),
                'comment' => $comment,
                'occurred_at' => now(),
            ]);

            return ['data' => $item->refresh(), 'replayed' => false];
        }, attempts: 3);
    }
}
