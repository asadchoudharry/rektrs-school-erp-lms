<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileReleaseArtifact;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveMobileReleaseArtifact
{
    public function handle(User $actor, MobileReleaseArtifact $artifact): MobileReleaseArtifact
    {
        Gate::forUser($actor)->authorize('mobile.releases.approve');
        $context = app(TenantContext::class);
        $approvedByHash = hash('sha256', $context->tenantId().':'.$actor->getKey());
        if (hash_equals($artifact->prepared_by_hash, $approvedByHash)) {
            throw ValidationException::withMessages(['approval' => 'Release preparation and approval require different actors.']);
        }
        if ($artifact->signing_identity_hash === null) {
            throw ValidationException::withMessages(['signing_identity_hash' => 'Verified platform signing evidence is required.']);
        }

        return DB::transaction(function () use ($artifact, $approvedByHash): MobileReleaseArtifact {
            $locked = MobileReleaseArtifact::query()->lockForUpdate()->findOrFail($artifact->getKey());
            if ($locked->status === 'approved') {
                return $locked;
            }
            if ($locked->status !== 'source_ready') {
                throw ValidationException::withMessages(['artifact' => 'Only source-ready release artifacts may be approved.']);
            }

            $locked->forceFill([
                'approved_by_hash' => $approvedByHash,
                'status' => 'approved',
                'approved_at' => now(),
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }
}
