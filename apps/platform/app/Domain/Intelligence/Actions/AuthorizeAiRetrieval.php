<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Intelligence\Models\AiRetrievalReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AuthorizeAiRetrieval
{
    /** @param array<string, mixed> $input
     * @return array{receipt:AiRetrievalReceipt,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('intelligence.retrieval.approve');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $input, $context, $institutionId): array {
            if ((int) $input['direct_identifier_count'] !== 0 || (int) $input['foreign_tenant_record_count'] !== 0) {
                throw ValidationException::withMessages(['evidence_references' => 'Retrieval approval fails closed when direct identifiers or foreign-tenant records are present.']);
            }
            if ((int) $input['citation_count'] !== count($input['evidence_references'])) {
                throw ValidationException::withMessages(['citation_count' => 'Every approved evidence reference requires a citation.']);
            }
            if ((int) $input['cohort_size'] < 20) {
                throw ValidationException::withMessages(['cohort_size' => 'AI retrieval requires the minimum aggregate cohort of 20.']);
            }

            $existing = AiRetrievalReceipt::query()->where('receipt_key', $input['receipt_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->aggregate_context_checksum, $input['aggregate_context_checksum'])) {
                    throw ValidationException::withMessages(['receipt_key' => 'Retrieval receipt was replayed with different aggregate evidence.']);
                }

                return ['receipt' => $existing, 'replayed' => true];
            }

            return [
                'receipt' => AiRetrievalReceipt::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    ...$input,
                    'status' => 'approved',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
