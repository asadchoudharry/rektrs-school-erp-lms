<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileReleaseArtifact;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordMobileReleaseArtifact
{
    /** @param array<string, mixed> $input
     * @return array{artifact:MobileReleaseArtifact,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.releases.prepare');
        $context = app(TenantContext::class);
        $preparedByHash = hash('sha256', $context->tenantId().':'.$actor->getKey());

        return DB::transaction(function () use ($input, $preparedByHash): array {
            $existing = MobileReleaseArtifact::query()
                ->where('artifact_key', $input['artifact_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->source_checksum !== $input['source_checksum']
                    || $existing->privacy_manifest_checksum !== $input['privacy_manifest_checksum']
                    || $existing->sbom_checksum !== $input['sbom_checksum']
                    || $existing->accessibility_report_checksum !== $input['accessibility_report_checksum']
                    || $existing->signing_identity_hash !== ($input['signing_identity_hash'] ?? null)
                ) {
                    throw ValidationException::withMessages([
                        'artifact_key' => 'Mobile release artifact was replayed with different evidence.',
                    ]);
                }

                return ['artifact' => $existing, 'replayed' => true];
            }

            return [
                'artifact' => MobileReleaseArtifact::query()->create([
                    ...$input,
                    'prepared_by_hash' => $preparedByHash,
                    'approved_by_hash' => null,
                    'status' => 'source_ready',
                    'approved_at' => null,
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
