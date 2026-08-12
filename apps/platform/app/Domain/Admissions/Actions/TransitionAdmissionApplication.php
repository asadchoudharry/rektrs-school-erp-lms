<?php

namespace App\Domain\Admissions\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplicationEvent;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TransitionAdmissionApplication
{
    private const TRANSITIONS = [
        'submitted' => ['under_review', 'withdrawn'],
        'under_review' => ['interview', 'waitlisted', 'offered', 'rejected'],
        'interview' => ['waitlisted', 'offered', 'rejected'],
        'waitlisted' => ['offered', 'rejected'],
        'offered' => ['accepted', 'expired'],
        'accepted' => [],
    ];

    /** @param array<string, mixed> $input */
    public function handle(User $actor, AdmissionApplication $application, array $input): AdmissionApplication
    {
        Gate::forUser($actor)->authorize('admissions.applications.decide');

        return DB::transaction(function () use ($actor, $application, $input): AdmissionApplication {
            $locked = AdmissionApplication::query()->lockForUpdate()->findOrFail($application->getKey());
            $target = $input['status'];

            if (! in_array($target, self::TRANSITIONS[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => "Application cannot move from {$locked->status} to {$target}.",
                ]);
            }

            if (
                in_array($target, ['offered', 'rejected', 'accepted'], true)
                && $locked->submitted_by === $actor->getKey()
            ) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different admissions decision maker.',
                ]);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => $target,
                'score_basis_points' => $input['score_basis_points'] ?? $locked->score_basis_points,
                'decided_at' => in_array($target, ['offered', 'rejected', 'accepted'], true) ? now() : null,
                'decided_by' => in_array($target, ['offered', 'rejected', 'accepted'], true)
                    ? $actor->getKey()
                    : null,
            ])->save();

            AdmissionApplicationEvent::query()->create([
                'admission_application_id' => $locked->getKey(),
                'from_status' => $from,
                'to_status' => $target,
                'reason' => $input['reason'] ?? null,
                'evidence' => $input['evidence'] ?? null,
                'actor_id' => $actor->getKey(),
                'occurred_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'admission.application.transitioned',
                'aggregate_type' => 'admission_application',
                'aggregate_id' => $locked->getKey(),
                'before' => ['status' => $from],
                'after' => ['status' => $target],
                'metadata' => ['maker_checker_enforced' => true],
            ]);

            return $locked->refresh();
        });
    }
}
