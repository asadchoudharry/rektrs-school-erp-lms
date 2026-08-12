<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseCandidate;
use App\Domain\Release\Models\ReleaseMigrationRehearsal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PrepareReleaseCandidate
{
    /** @param array<string, mixed> $input
     * @return array{candidate:ReleaseCandidate,replayed:bool}
     */
    public function handle(User $actor, ReleaseMigrationRehearsal $rehearsal, array $input): array
    {
        Gate::forUser($actor)->authorize('release.candidates.prepare');

        if ($rehearsal->status !== 'reconciled') {
            throw ValidationException::withMessages(['rehearsal' => 'A release candidate requires a reconciled migration rehearsal.']);
        }

        $preparedByHash = hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());

        return DB::transaction(function () use ($input, $preparedByHash, $rehearsal): array {
            $existing = ReleaseCandidate::query()->where('candidate_key', $input['candidate_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->evidence_manifest_checksum, $input['evidence_manifest_checksum'])) {
                    throw ValidationException::withMessages(['candidate_key' => 'Release candidate was replayed with different evidence.']);
                }

                return ['candidate' => $existing, 'replayed' => true];
            }

            return [
                'candidate' => ReleaseCandidate::query()->create([
                    'release_migration_rehearsal_id' => $rehearsal->getKey(),
                    ...$input,
                    'prepared_by_hash' => $preparedByHash,
                    'approved_by_hash' => null,
                    'status' => 'evidence_ready',
                    'approved_at' => null,
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
