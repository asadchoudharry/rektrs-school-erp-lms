<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseUatSignoff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SignOffReleaseUat
{
    /** @param array<string, mixed> $input
     * @return array{signoff:ReleaseUatSignoff,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('release.uat.sign');
        $signedByHash = hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());

        return DB::transaction(function () use ($input, $signedByHash): array {
            $existing = ReleaseUatSignoff::query()->where('signoff_key', $input['signoff_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->evidence_checksum, $input['evidence_checksum'])) {
                    throw ValidationException::withMessages(['signoff_key' => 'UAT sign-off was replayed with different evidence.']);
                }

                return ['signoff' => $existing, 'replayed' => true];
            }

            $signed = (int) $input['journey_count'] === (int) $input['passed_journey_count']
                && (int) $input['blocking_defect_count'] === 0;

            return [
                'signoff' => ReleaseUatSignoff::query()->create([
                    ...$input,
                    'signed_by_hash' => $signedByHash,
                    'status' => $signed ? 'signed' : 'blocked',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
