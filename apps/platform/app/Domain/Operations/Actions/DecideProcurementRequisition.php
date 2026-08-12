<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\ProcurementRequisition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideProcurementRequisition
{
    public function handle(User $actor, ProcurementRequisition $requisition, string $decision): ProcurementRequisition
    {
        Gate::forUser($actor)->authorize('operations.procurement.requisitions.decide');
        if ($requisition->status !== 'review_ready') {
            throw ValidationException::withMessages(['requisition' => 'Only a review-ready requisition may be decided.']);
        }
        if ((string) $requisition->requested_by === (string) $actor->getKey()) {
            throw ValidationException::withMessages(['actor' => 'Requester cannot approve their own requisition.']);
        }

        return DB::transaction(function () use ($actor, $decision, $requisition): ProcurementRequisition {
            $locked = ProcurementRequisition::query()->lockForUpdate()->findOrFail($requisition->getKey());
            $locked->update(['status' => $decision, 'approved_by' => $actor->getKey(), 'approved_at' => now()]);
            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "operations.procurement.requisition_{$decision}",
                'aggregate_type' => 'procurement_requisition',
                'aggregate_id' => $locked->getKey(),
                'after' => ['status' => $decision, 'total_minor' => $locked->total_minor],
                'metadata' => ['control_checksum' => $locked->control_checksum],
                'occurred_at' => now(),
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }
}
