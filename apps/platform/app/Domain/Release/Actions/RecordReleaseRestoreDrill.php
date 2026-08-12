<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseRestoreDrill;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordReleaseRestoreDrill
{
    /** @param array<string, mixed> $input
     * @return array{drill:ReleaseRestoreDrill,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('release.restore.verify');
        $tenantId = app(TenantContext::class)->tenantId();
        $executedByHash = hash('sha256', $tenantId.':'.$input['executed_by']);
        $verifiedByHash = hash('sha256', $tenantId.':'.$actor->getKey());

        if (hash_equals($executedByHash, $verifiedByHash)) {
            throw ValidationException::withMessages([
                'executed_by' => 'Restore execution and verification require different actors.',
            ]);
        }

        return DB::transaction(function () use ($input, $executedByHash, $verifiedByHash): array {
            $existing = ReleaseRestoreDrill::query()->where('drill_key', $input['drill_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->verification_checksum, $input['verification_checksum'])) {
                    throw ValidationException::withMessages(['drill_key' => 'Restore drill was replayed with different evidence.']);
                }

                return ['drill' => $existing, 'replayed' => true];
            }

            $passed = (bool) $input['control_totals_match']
                && (int) $input['measured_rpo_seconds'] <= 900
                && (int) $input['measured_rto_seconds'] <= 7200;

            return [
                'drill' => ReleaseRestoreDrill::query()->create([
                    ...$input,
                    'executed_by_hash' => $executedByHash,
                    'verified_by_hash' => $verifiedByHash,
                    'status' => $passed ? 'passed' : 'blocked',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
