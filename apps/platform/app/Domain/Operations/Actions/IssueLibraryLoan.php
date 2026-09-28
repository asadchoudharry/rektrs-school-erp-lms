<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\LibraryLoan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class IssueLibraryLoan
{
    /** @param array<string, mixed> $input
     * @return array{loan:LibraryLoan,replayed:bool}
     */
    public function handle(User $actor, LibraryItem $item, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.library.issue');
        $tenantId = app(TenantContext::class)->tenantId();
        $key = trim((string) $input['loan_key']);
        $requestChecksum = $this->requestChecksum([
            'tenant_id' => $tenantId,
            'library_item_id' => (string) $item->getKey(),
            'actor_id' => (string) $actor->getKey(),
            'input' => $input,
        ]);

        return DB::transaction(function () use ($actor, $input, $item, $key, $requestChecksum, $tenantId): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["operations-library-loan:{$tenantId}:{$key}"],
            );

            $existing = LibraryLoan::query()->where('loan_key', $key)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($this->receiptMatches(
                    tenantId: $tenantId,
                    aggregateId: (string) $existing->getKey(),
                    actorId: (string) $actor->getKey(),
                    requestChecksum: $requestChecksum,
                )) {
                    return ['loan' => $existing, 'replayed' => true];
                }

                throw ValidationException::withMessages([
                    'loan_key' => 'Library loan replay does not match the original accession, borrower, actor or evidence.',
                ]);
            }

            $lockedItem = LibraryItem::query()->lockForUpdate()->findOrFail($item->getKey());
            if ($lockedItem->status !== 'available') {
                throw ValidationException::withMessages(['library_item' => 'Only an available accession may be issued.']);
            }

            $loan = LibraryLoan::query()->create([
                'library_item_id' => $lockedItem->getKey(),
                'borrower_type' => $input['borrower_type'],
                'borrower_id' => $input['borrower_id'],
                'loan_key' => $key,
                'issued_at' => $input['issued_at'],
                'due_at' => $input['due_at'],
                'status' => 'issued',
                'condition_out_checksum' => $input['condition_out_checksum'],
                'issued_by' => $actor->getKey(),
            ]);
            $lockedItem->update(['status' => 'on_loan']);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'operations.library.loan_issued',
                'aggregate_type' => 'library_loan',
                'aggregate_id' => $loan->getKey(),
                'after' => [
                    'accession_number' => $lockedItem->accession_number,
                    'borrower_type' => $loan->borrower_type,
                    'due_at' => $loan->due_at,
                ],
                'metadata' => [
                    'loan_key_hash' => hash('sha256', $key),
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['loan' => $loan, 'replayed' => false];
        }, attempts: 3);
    }

    private function receiptMatches(
        string $tenantId,
        string $aggregateId,
        string $actorId,
        string $requestChecksum,
    ): bool {
        $receipt = AuditEvent::query()
            ->where('tenant_id', $tenantId)
            ->where('action', 'operations.library.loan_issued')
            ->where('aggregate_id', $aggregateId)
            ->where('actor_id', $actorId)
            ->orderByDesc('occurred_at')
            ->first();
        $metadata = $receipt?->getAttribute('metadata');
        $recorded = is_array($metadata) ? ($metadata['request_checksum'] ?? null) : null;

        return is_string($recorded) && hash_equals($recorded, $requestChecksum);
    }

    /** @param array<string, mixed> $payload */
    private function requestChecksum(array $payload): string
    {
        return hash('sha256', json_encode($this->canonicalize($payload), JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
