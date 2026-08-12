<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LearningArtifact;
use App\Domain\Learning\Models\LmsInteroperabilityPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveLmsInteroperabilityPackage
{
    public function handle(User $actor, LmsInteroperabilityPackage $package, string $decision): LmsInteroperabilityPackage
    {
        Gate::forUser($actor)->authorize('lms.interoperability.approve');
        $context = app(TenantContext::class);

        return DB::transaction(function () use ($actor, $context, $decision, $package): LmsInteroperabilityPackage {
            $locked = LmsInteroperabilityPackage::query()->lockForUpdate()->findOrFail($package->getKey());
            if ($locked->status !== 'review_ready') {
                throw ValidationException::withMessages(['package' => 'Only a review-ready package can be decided.']);
            }
            if ((string) $locked->requested_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different interoperability approver.',
                ]);
            }
            $approved = $decision === 'approved';
            $locked->update([
                'status' => $approved ? 'approved' : 'rejected',
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ]);
            LearningArtifact::query()->whereKey($locked->learning_artifact_id)->update([
                'status' => $approved ? 'ready' : 'rejected',
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.interoperability.decided',
                'aggregate_type' => 'lms_interoperability_package',
                'aggregate_id' => $locked->getKey(),
                'after' => ['status' => $locked->status],
                'metadata' => ['manifest_checksum' => $locked->manifest_checksum],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
