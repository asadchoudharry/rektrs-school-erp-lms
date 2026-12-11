<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\FrontOfficeVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterFrontOfficeVisit
{
    /** @param array<string, mixed> $input
     * @return array{visit:FrontOfficeVisit,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.front_office.visits.register');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);

        return DB::transaction(function () use ($actor, $campusId, $context, $input, $institutionId): array {
            $existing = FrontOfficeVisit::query()
                ->where('visit_key', $input['visit_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['visit' => $existing, 'replayed' => true];
            }

            $visit = FrontOfficeVisit::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'visit_key' => $input['visit_key'],
                'visitor_reference_hash' => $input['visitor_reference_hash'],
                'contact_reference_hash' => $input['contact_reference_hash'] ?? null,
                'purpose_code' => $input['purpose_code'],
                'host_user_id' => $input['host_user_id'] ?? null,
                'gate_pass_number' => $input['gate_pass_number'],
                'allowed_areas' => $input['allowed_areas'],
                'consent_basis' => $input['consent_basis'],
                'status' => 'expected',
                'expected_at' => $input['expected_at'],
                'retention_expires_at' => $input['retention_expires_at'],
                'recorded_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.front_office.visit_registered',
                'aggregate_type' => 'front_office_visit',
                'aggregate_id' => $visit->getKey(),
                'after' => [
                    'purpose_code' => $visit->purpose_code,
                    'gate_pass_number' => $visit->gate_pass_number,
                    'status' => 'expected',
                    'retention_expires_at' => $visit->retention_expires_at,
                ],
                'metadata' => ['visit_key_hash' => hash('sha256', $input['visit_key'])],
                'occurred_at' => now(),
            ]);

            return ['visit' => $visit, 'replayed' => false];
        }, attempts: 3);
    }
}
