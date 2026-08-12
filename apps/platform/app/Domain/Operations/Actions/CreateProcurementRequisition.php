<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\ProcurementRequisition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateProcurementRequisition
{
    /** @param array<string, mixed> $input
     * @return array{requisition:ProcurementRequisition,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.procurement.requisitions.create');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): array {
            $existing = ProcurementRequisition::query()
                ->where('requisition_key', $input['requisition_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['requisition' => $existing, 'replayed' => true];
            }
            $total = collect($input['lines'])->sum(
                fn (array $line): int => (int) $line['quantity'] * (int) $line['unit_price_minor'],
            );
            if ($total !== (int) $input['total_minor']) {
                throw ValidationException::withMessages([
                    'total_minor' => 'Requisition total must equal the sum of integer line totals.',
                ]);
            }
            $canonical = json_encode($input['lines'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (! hash_equals(hash('sha256', $canonical), (string) $input['control_checksum'])) {
                throw ValidationException::withMessages(['control_checksum' => 'Requisition control checksum does not match.']);
            }
            $requisition = ProcurementRequisition::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'requisition_key' => $input['requisition_key'],
                'department_code' => $input['department_code'],
                'lines' => $input['lines'],
                'total_minor' => $total,
                'currency' => $input['currency'],
                'purpose' => $input['purpose'],
                'control_checksum' => $input['control_checksum'],
                'status' => 'review_ready',
                'requested_by' => $actor->getKey(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.procurement.requisition_created',
                'aggregate_type' => 'procurement_requisition',
                'aggregate_id' => $requisition->getKey(),
                'after' => ['status' => 'review_ready', 'total_minor' => $total],
                'metadata' => ['control_checksum' => $requisition->control_checksum],
                'occurred_at' => now(),
            ]);

            return ['requisition' => $requisition, 'replayed' => false];
        }, attempts: 3);
    }
}
