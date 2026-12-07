<?php

namespace App\Domain\Academics\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Models\SubjectOffering;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class UpdateSubjectOffering
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, string $id, array $input): SubjectOffering
    {
        Gate::forUser($actor)->authorize('academics.sessions.manage');
        $context = app(TenantContext::class);

        return DB::transaction(function () use ($actor, $id, $input, $context): SubjectOffering {
            $offering = SubjectOffering::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($offering->academic_session_id !== $context->academicSessionId()) {
                throw ValidationException::withMessages(['subject_offering_id' => 'Offering is outside the active academic session.']);
            }

            $before = ['credits' => $offering->credits, 'status' => $offering->status];
            $offering->fill($input);
            $offering->save();

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'academics.subject_offering.updated',
                'aggregate_type' => 'subject_offering',
                'aggregate_id' => $offering->getKey(),
                'before' => $before,
                'after' => ['credits' => $offering->credits, 'status' => $offering->status],
                'occurred_at' => now(),
            ]);

            return $offering->load(['subject', 'academicSection.academicClass']);
        }, attempts: 3);
    }
}
