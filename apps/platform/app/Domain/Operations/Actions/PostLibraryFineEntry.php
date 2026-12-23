<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\LibraryFineEntry;
use App\Domain\Operations\Models\LibraryLoan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PostLibraryFineEntry
{
    /** @param array<string, mixed> $input
     * @return array{entry:LibraryFineEntry,replayed:bool}
     */
    public function handle(User $actor, LibraryLoan $loan, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.library.fines.post');

        return DB::transaction(function () use ($actor, $input, $loan): array {
            $locked = LibraryLoan::query()->lockForUpdate()->findOrFail($loan->getKey());
            if (str_starts_with((string) $input['entry_key'], 'system-overdue:')) {
                throw ValidationException::withMessages(['entry_key' => 'The system overdue charge key is reserved.']);
            }
            $existing = LibraryFineEntry::query()->where('entry_key', $input['entry_key'])->lockForUpdate()->first();
            if ($existing) {
                if (
                    $existing->library_loan_id !== $locked->getKey()
                    || $existing->posted_by !== $actor->getKey()
                    || $existing->entry_type !== $input['entry_type']
                    || (int) $existing->amount_minor !== (int) $input['amount_minor']
                    || $existing->currency !== $input['currency']
                    || $existing->reason_code !== $input['reason_code']
                    || $existing->evidence_checksum !== $input['evidence_checksum']
                ) {
                    throw ValidationException::withMessages(['entry_key' => 'Fine entry replay differs from the original request.']);
                }

                return ['entry' => $existing, 'replayed' => true];
            }
            $amount = (int) $input['amount_minor'];
            if ($input['entry_type'] === 'charge' && $amount <= 0) {
                throw ValidationException::withMessages(['amount_minor' => 'A fine charge must be positive.']);
            }
            if (in_array($input['entry_type'], ['waiver', 'payment'], true) && $amount >= 0) {
                throw ValidationException::withMessages(['amount_minor' => 'A waiver or payment must be a negative ledger entry.']);
            }
            $entry = LibraryFineEntry::query()->create([
                'library_loan_id' => $loan->getKey(),
                'entry_key' => $input['entry_key'],
                'entry_type' => $input['entry_type'],
                'amount_minor' => $amount,
                'currency' => $input['currency'],
                'reason_code' => $input['reason_code'],
                'evidence_checksum' => $input['evidence_checksum'],
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.library.fine_entry_posted',
                'aggregate_type' => 'library_fine_entry',
                'aggregate_id' => $entry->getKey(),
                'after' => ['entry_type' => $entry->entry_type, 'amount_minor' => $entry->amount_minor],
                'metadata' => ['evidence_checksum' => $entry->evidence_checksum],
                'occurred_at' => now(),
            ]);

            return ['entry' => $entry, 'replayed' => false];
        }, attempts: 3);
    }
}
