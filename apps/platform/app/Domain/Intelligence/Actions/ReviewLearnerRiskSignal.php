<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Intelligence\Models\LearnerRiskSignal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReviewLearnerRiskSignal
{
    public function handle(User $actor, LearnerRiskSignal $signal, string $decision, string $reasonCode): LearnerRiskSignal
    {
        Gate::forUser($actor)->authorize('intelligence.risk_signals.review');

        return DB::transaction(function () use ($actor, $signal, $decision, $reasonCode): LearnerRiskSignal {
            $locked = LearnerRiskSignal::query()->whereKey($signal->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_review') {
                throw ValidationException::withMessages(['decision' => 'Only a pending signal may be reviewed.']);
            }
            if ((string) $locked->generated_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages(['decision' => 'Maker-checker requires a different risk-signal reviewer.']);
            }

            $locked->forceFill([
                'status' => $decision,
                'reviewed_by' => $actor->getKey(),
                'review_reason_code' => $reasonCode,
                'reviewed_at' => now(),
            ])->save();

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'intelligence.risk_signal.reviewed',
                'aggregate_type' => 'learner_risk_signal',
                'aggregate_id' => $locked->getKey(),
                'before' => ['status' => 'pending_review'],
                'after' => ['status' => $decision, 'reason_code' => $reasonCode],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
