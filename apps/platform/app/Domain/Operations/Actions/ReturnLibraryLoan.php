<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\LibraryFineEntry;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\LibraryLoan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReturnLibraryLoan
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, LibraryLoan $loan, array $input): LibraryLoan
    {
        Gate::forUser($actor)->authorize('operations.library.return');

        return DB::transaction(function () use ($actor, $input, $loan): LibraryLoan {
            $locked = LibraryLoan::query()->lockForUpdate()->findOrFail($loan->getKey());
            if (! in_array($locked->status, ['issued', 'overdue'], true)) {
                throw ValidationException::withMessages(['loan' => 'Only an issued or overdue loan may be returned.']);
            }
            $item = LibraryItem::query()->lockForUpdate()->findOrFail($locked->library_item_id);
            $fine = $locked->circulation_rule_snapshot === null
                ? $input['fine_minor']
                : app(ManageLibraryCirculationRules::class)->fine($locked, (string) $input['returned_at']);
            $locked->update([
                'returned_at' => $input['returned_at'],
                'status' => $input['item_status'] === 'available' ? 'returned' : $input['item_status'],
                'fine_minor' => $fine,
                'condition_in_checksum' => $input['condition_in_checksum'],
                'returned_by' => $actor->getKey(),
            ]);
            $item->update(['status' => $input['item_status']]);

            $snapshot = $locked->circulation_rule_snapshot;
            if ($snapshot !== null && $fine > 0) {
                // A return posts only the deterministic charge derived from the captured rule.
                $entry = LibraryFineEntry::query()->create([
                    'library_loan_id' => $locked->getKey(),
                    'entry_key' => 'system-overdue:'.$locked->getKey(),
                    'entry_type' => 'charge',
                    'amount_minor' => $fine,
                    'currency' => $snapshot['currency'],
                    'reason_code' => 'circulation_overdue',
                    'evidence_checksum' => hash('sha256', json_encode([$locked->getKey(), $snapshot, $locked->returned_at, $fine], JSON_THROW_ON_ERROR)),
                    'posted_by' => $actor->getKey(),
                    'posted_at' => now(),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => app(TenantContext::class)->tenantId(),
                    'actor_id' => $actor->getKey(),
                    'action' => 'operations.library.fine_entry_posted',
                    'aggregate_type' => 'library_fine_entry',
                    'aggregate_id' => $entry->getKey(),
                    'after' => ['entry_type' => 'charge', 'amount_minor' => $fine],
                    'metadata' => ['evidence_checksum' => $entry->evidence_checksum],
                    'occurred_at' => now(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.library.loan_returned',
                'aggregate_type' => 'library_loan',
                'aggregate_id' => $locked->getKey(),
                'after' => [
                    'status' => $locked->status,
                    'item_status' => $item->status,
                    'fine_minor' => $locked->fine_minor,
                    'returned_at' => $locked->returned_at,
                ],
                'metadata' => ['condition_checksum' => $locked->condition_in_checksum],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
