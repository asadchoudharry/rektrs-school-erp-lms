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

        return DB::transaction(function () use ($actor, $input, $item): array {
            $existing = LibraryLoan::query()->where('loan_key', $input['loan_key'])->lockForUpdate()->first();
            if ($existing) {
                return ['loan' => $existing, 'replayed' => true];
            }

            $lockedItem = LibraryItem::query()->lockForUpdate()->findOrFail($item->getKey());
            if ($lockedItem->status !== 'available') {
                throw ValidationException::withMessages(['library_item' => 'Only an available accession may be issued.']);
            }

            $loan = LibraryLoan::query()->create([
                'library_item_id' => $lockedItem->getKey(),
                'borrower_type' => $input['borrower_type'],
                'borrower_id' => $input['borrower_id'],
                'loan_key' => $input['loan_key'],
                'issued_at' => $input['issued_at'],
                'due_at' => $input['due_at'],
                'status' => 'issued',
                'condition_out_checksum' => $input['condition_out_checksum'],
                'issued_by' => $actor->getKey(),
            ]);
            $lockedItem->update(['status' => 'on_loan']);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.library.loan_issued',
                'aggregate_type' => 'library_loan',
                'aggregate_id' => $loan->getKey(),
                'after' => [
                    'accession_number' => $lockedItem->accession_number,
                    'borrower_type' => $loan->borrower_type,
                    'due_at' => $loan->due_at,
                ],
                'metadata' => ['loan_key_hash' => hash('sha256', $input['loan_key'])],
                'occurred_at' => now(),
            ]);

            return ['loan' => $loan, 'replayed' => false];
        }, attempts: 3);
    }
}
