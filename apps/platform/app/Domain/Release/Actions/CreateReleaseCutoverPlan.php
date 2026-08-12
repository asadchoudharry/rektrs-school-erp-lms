<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseCandidate;
use App\Domain\Release\Models\ReleaseCutoverPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateReleaseCutoverPlan
{
    /** @param array<string, mixed> $input
     * @return array{plan:ReleaseCutoverPlan,replayed:bool}
     */
    public function handle(User $actor, ReleaseCandidate $candidate, array $input): array
    {
        Gate::forUser($actor)->authorize('release.cutovers.prepare');
        if ($candidate->status !== 'evidence_ready' || $candidate->evidence_expires_at->isPast()) {
            throw ValidationException::withMessages(['candidate' => 'Cutover planning requires current evidence-ready candidate data.']);
        }

        $preparedByHash = hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());

        return DB::transaction(function () use ($candidate, $input, $preparedByHash): array {
            $existing = ReleaseCutoverPlan::query()->where('plan_key', $input['plan_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->rollback_plan_checksum, $input['rollback_plan_checksum'])) {
                    throw ValidationException::withMessages(['plan_key' => 'Cutover plan was replayed with different rollback evidence.']);
                }

                return ['plan' => $existing, 'replayed' => true];
            }

            return [
                'plan' => ReleaseCutoverPlan::query()->create([
                    'release_candidate_id' => $candidate->getKey(),
                    ...$input,
                    'prepared_by_hash' => $preparedByHash,
                    'status' => 'dry_run_ready',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
