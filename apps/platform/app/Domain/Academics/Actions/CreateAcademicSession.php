<?php

namespace App\Domain\Academics\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Support\CurrentAcademicSessionLock;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\ControlPlane\Models\Campus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateAcademicSession
{
    public function __construct(
        private readonly CurrentAcademicSessionLock $currentSessionLock,
    ) {}

    /**
     * @param array{
     *   code:string,
     *   name:string,
     *   starts_on:string,
     *   ends_on:string,
     *   status:string,
     *   is_current:bool
     * } $input
     */
    public function handle(User $actor, array $input): AcademicSession
    {
        Gate::forUser($actor)->authorize('academics.sessions.manage');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages([
                'context' => 'Institution context is required.',
            ]);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages([
                'context' => 'Campus context is required.',
            ]);

        return DB::transaction(function () use (
            $actor,
            $campusId,
            $context,
            $input,
            $institutionId,
        ): AcademicSession {
            Campus::query()
                ->where('tenant_id', $context->tenantId())
                ->where('institution_id', $institutionId)
                ->whereKey($campusId)
                ->where('status', 'active')
                ->firstOrFail();

            if ($input['is_current']) {
                $this->currentSessionLock->acquire($context->tenantId(), $campusId);

                AcademicSession::query()
                    ->where('campus_id', $campusId)
                    ->where('is_current', true)
                    ->lockForUpdate()
                    ->update(['is_current' => false]);
            }

            $session = AcademicSession::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'code' => $input['code'],
                'name' => $input['name'],
                'starts_on' => $input['starts_on'],
                'ends_on' => $input['ends_on'],
                'status' => $input['status'],
                'is_current' => $input['is_current'],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'academics.session.created',
                'aggregate_type' => 'academic_session',
                'aggregate_id' => $session->getKey(),
                'after' => [
                    'campus_id' => $campusId,
                    'code' => $session->code,
                    'status' => $session->status,
                    'is_current' => $session->is_current,
                ],
                'occurred_at' => now(),
            ]);

            return $session;
        }, attempts: 3);
    }
}
