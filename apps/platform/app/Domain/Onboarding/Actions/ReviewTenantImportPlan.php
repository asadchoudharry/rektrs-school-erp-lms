<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReviewTenantImportPlan
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $planId, string $evidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.onboarding.approve');

        return DB::transaction(function () use ($actor, $planId, $evidenceChecksum): object {
            $tenantId = $this->tenantContext->tenantId();
            $plan = DB::table('tenant_import_plans')
                ->where('tenant_id', $tenantId)
                ->where('id', $planId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = OnboardingEvidence::actorHash($actor);

            if ($plan->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Import request and approval require different actors.',
                ]);
            }
            if ($plan->status !== 'pending_review') {
                return $plan;
            }

            $passes = (int) $plan->source_row_count === (int) $plan->target_row_count
                && (int) $plan->blocking_item_count === 0;
            DB::table('tenant_import_plans')->where('id', $plan->id)->update([
                'status' => $passes ? 'approved' : 'blocked',
                'reviewed_by_hash' => $actorHash,
                'review_evidence_checksum' => $evidenceChecksum,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.onboarding.import.reviewed',
                'aggregate_type' => 'tenant_import_plan',
                'aggregate_id' => $plan->id,
                'after' => ['status' => $passes ? 'approved' : 'blocked'],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_import_plans')->where('id', $plan->id)->first();
        }, attempts: 3);
    }
}
