<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\ResultAcknowledgement;
use App\Domain\AcademicOperations\Models\ResultPublication;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AcknowledgeResultPublication
{
    /** @param array<string, mixed> $input */
    public function handle(
        User $actor,
        ResultPublication $publication,
        array $input,
    ): ResultAcknowledgement {
        Gate::forUser($actor)->authorize('exams.results.acknowledge');

        if (! in_array($publication->status, ['published', 'delivered'], true)) {
            throw ValidationException::withMessages([
                'publication' => 'Only a delivered or published result may be acknowledged.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input, $publication): ResultAcknowledgement {
            $receipt = ResultAcknowledgement::query()->firstOrCreate(
                [
                    'result_publication_id' => $publication->getKey(),
                    'recipient_type' => $input['recipient_type'],
                    'recipient_id' => $input['recipient_id'],
                ],
                [
                    'channel' => $input['channel'] ?? 'portal',
                    'receipt_hash' => hash(
                        'sha256',
                        implode(':', [
                            $publication->getKey(),
                            $input['recipient_type'],
                            $input['recipient_id'],
                            $actor->getKey(),
                        ]),
                    ),
                    'acknowledged_at' => now(),
                ],
            );

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'result.publication.acknowledged',
                'aggregate_type' => 'result_publication',
                'aggregate_id' => $publication->getKey(),
                'after' => [
                    'recipient_type' => $input['recipient_type'],
                    'channel' => $receipt->channel,
                ],
                'metadata' => ['receipt_hash' => $receipt->receipt_hash],
                'occurred_at' => now(),
            ]);

            return $receipt;
        }, attempts: 3);
    }
}
