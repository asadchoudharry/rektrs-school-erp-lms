<?php

namespace App\Domain\Academics\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Models\Subject;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateSubject
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): Subject
    {
        Gate::forUser($actor)->authorize('academics.sessions.manage');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $input, $context, $institutionId): Subject {
            $code = strtoupper(trim((string) $input['code']));
            $lockKey = implode(':', ['academic-subject', $context->tenantId(), $institutionId, $code]);
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockKey]);

            if (Subject::query()->where('institution_id', $institutionId)->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => 'This subject code already exists.']);
            }

            $subject = Subject::query()->create([
                'institution_id' => $institutionId,
                'code' => $code,
                'name' => trim((string) $input['name']),
                'subject_type' => $input['subject_type'],
                'status' => $input['status'],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'academics.subject.created',
                'aggregate_type' => 'subject',
                'aggregate_id' => $subject->getKey(),
                'after' => [
                    'institution_id' => $institutionId,
                    'code' => $code,
                    'name' => trim((string) $input['name']),
                    'subject_type' => $input['subject_type'],
                    'status' => $input['status'],
                ],
                'occurred_at' => now(),
            ]);

            return $subject;
        }, attempts: 3);
    }
}
