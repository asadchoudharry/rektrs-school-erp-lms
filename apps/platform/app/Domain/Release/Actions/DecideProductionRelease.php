<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseCandidate;
use App\Domain\Release\Models\ReleaseCutoverPlan;
use App\Domain\Release\Models\ReleaseDecision;
use App\Domain\Release\Models\ReleaseEvidenceRun;
use App\Domain\Release\Models\ReleaseRestoreDrill;
use App\Domain\Release\Models\ReleaseUatSignoff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideProductionRelease
{
    private const REQUIRED_UAT_COHORTS = [
        'institution_administrator',
        'teacher_examination',
        'finance_admissions',
        'student_guardian',
    ];

    /** @param array<string, mixed> $input */
    public function handle(User $actor, ReleaseCandidate $candidate, ReleaseCutoverPlan $plan, array $input): ReleaseDecision
    {
        Gate::forUser($actor)->authorize('release.decisions.make');
        $decidedByHash = hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());

        if (hash_equals($candidate->prepared_by_hash, $decidedByHash)) {
            throw ValidationException::withMessages(['decision' => 'Release preparation and go-live decision require different actors.']);
        }
        if ($candidate->evidence_expires_at->isPast()) {
            throw ValidationException::withMessages(['candidate' => 'Expired release evidence fails closed.']);
        }

        $uatReady = collect(self::REQUIRED_UAT_COHORTS)->every(
            fn (string $cohort): bool => ReleaseUatSignoff::query()
                ->where('cohort', $cohort)
                ->where('status', 'signed')
                ->exists(),
        );
        $restoreReady = ReleaseRestoreDrill::query()->where('status', 'passed')->exists();
        $securityReady = ReleaseEvidenceRun::query()
            ->where('evidence_type', 'cross_tenant_security')
            ->where('status', 'passed')
            ->exists();
        $runtimeReady = ReleaseEvidenceRun::query()
            ->where('evidence_type', 'runtime_acceptance')
            ->where('status', 'passed')
            ->exists();

        if ($input['decision'] === 'go' && (! $uatReady || ! $restoreReady || ! $securityReady || ! $runtimeReady)) {
            throw ValidationException::withMessages([
                'decision' => 'Production release fails closed until UAT, restore, cross-tenant security and runtime evidence all pass.',
            ]);
        }

        return DB::transaction(function () use ($candidate, $plan, $input, $decidedByHash): ReleaseDecision {
            $decision = ReleaseDecision::query()->create([
                'release_candidate_id' => $candidate->getKey(),
                'release_cutover_plan_id' => $plan->getKey(),
                ...$input,
                'decided_by_hash' => $decidedByHash,
                'status' => $input['decision'] === 'go' ? 'authorized' : 'blocked',
                'decided_at' => now(),
            ]);

            $candidate->forceFill([
                'approved_by_hash' => $input['decision'] === 'go' ? $decidedByHash : null,
                'status' => $input['decision'] === 'go' ? 'approved' : 'blocked',
                'approved_at' => $input['decision'] === 'go' ? now() : null,
            ])->save();

            return $decision;
        }, attempts: 3);
    }
}
