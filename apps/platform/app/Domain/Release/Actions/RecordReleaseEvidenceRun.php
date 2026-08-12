<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseEvidenceRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordReleaseEvidenceRun
{
    /** @param array<string, mixed> $input
     * @return array{run:ReleaseEvidenceRun,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('release.evidence.record');
        $actorHash = hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());

        return DB::transaction(function () use ($input, $actorHash): array {
            $existing = ReleaseEvidenceRun::query()->where('run_key', $input['run_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->result_checksum, $input['result_checksum'])) {
                    throw ValidationException::withMessages(['run_key' => 'Release evidence was replayed with different results.']);
                }

                return ['run' => $existing, 'replayed' => true];
            }

            $passed = (int) $input['scenario_count'] === (int) $input['passed_scenario_count']
                && (int) $input['critical_failure_count'] === 0
                && (int) $input['foreign_tenant_access_count'] === 0;

            return [
                'run' => ReleaseEvidenceRun::query()->create([
                    ...$input,
                    'executed_by_hash' => $actorHash,
                    'status' => $passed ? 'passed' : 'blocked',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
