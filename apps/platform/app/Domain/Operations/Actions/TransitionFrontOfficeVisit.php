<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\FrontOfficeVisit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TransitionFrontOfficeVisit
{
    private const ALLOWED = ['expected' => 'checked_in', 'checked_in' => 'checked_out'];

    public function handle(User $actor, FrontOfficeVisit $visit, string $toStatus, string $evidenceChecksum): FrontOfficeVisit
    {
        Gate::forUser($actor)->authorize('operations.front_office.visits.transition');

        return DB::transaction(function () use ($actor, $evidenceChecksum, $toStatus, $visit): FrontOfficeVisit {
            $locked = app(ManageGatePasses::class)->scopedVisits()->lockForUpdate()->findOrFail($visit->getKey());
            if ($toStatus === 'checked_in' && Carbon::parse($locked->retention_expires_at)->isPast()) {
                throw ValidationException::withMessages(['to_status' => 'An expired gate pass cannot be admitted.']);
            }
            if ((self::ALLOWED[$locked->status] ?? null) !== $toStatus) {
                throw ValidationException::withMessages([
                    'to_status' => "A visit cannot transition from {$locked->status} to {$toStatus}.",
                ]);
            }
            $at = now();
            $locked->update([
                'status' => $toStatus,
                'checked_in_at' => $toStatus === 'checked_in' ? $at : $locked->checked_in_at,
                'checked_out_at' => $toStatus === 'checked_out' ? $at : null,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "operations.front_office.{$toStatus}",
                'aggregate_type' => 'front_office_visit',
                'aggregate_id' => $locked->getKey(),
                'after' => ['status' => $toStatus, 'occurred_at' => $at],
                'metadata' => ['evidence_checksum' => $evidenceChecksum],
                'occurred_at' => $at,
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
