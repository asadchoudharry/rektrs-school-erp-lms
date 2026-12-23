<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\FrontOfficeVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageGatePasses
{
    /** @return Builder<FrontOfficeVisit> */
    public function scopedVisits(): Builder
    {
        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        $campus = $context->campusId();
        abort_unless(is_string($institution) && is_string($campus), 422, 'School context is required.');

        return FrontOfficeVisit::query()->where('institution_id', $institution)->where('campus_id', $campus);
    }

    /** @return Builder<FrontOfficeVisit> */
    public function passes(User $actor): Builder
    {
        $query = $this->scopedVisits();
        Gate::forUser($actor)->authorize('operations.front_office.read');

        return $query;
    }

    public function transition(User $actor, string $id, string $status, string $checksum): FrontOfficeVisit
    {
        Gate::forUser($actor)->authorize('operations.front_office.visits.transition');

        return DB::transaction(function () use ($actor, $id, $status, $checksum): FrontOfficeVisit {
            $visit = $this->scopedVisits()->lockForUpdate()->findOrFail($id);
            $action = 'operations.front_office.'.$status;
            if ($visit->status === $status) {
                $event = AuditEvent::query()->where('tenant_id', app(TenantContext::class)->tenantId())
                    ->where('aggregate_type', 'front_office_visit')->where('aggregate_id', $id)
                    ->where('action', $action)->where('actor_id', $actor->getKey())
                    ->where('metadata->evidence_checksum', $checksum)->exists();
                if ($event) {
                    return $visit;
                }
                throw ValidationException::withMessages(['to_status' => 'Gate pass transition replay does not match the original actor or evidence.']);
            }
            if ($status === 'checked_in' && Carbon::parse($visit->retention_expires_at)->isPast()) {
                throw ValidationException::withMessages(['to_status' => 'An expired gate pass cannot be admitted.']);
            }

            return app(TransitionFrontOfficeVisit::class)->handle($actor, $visit, $status, $checksum);
        }, attempts: 3);
    }

    /** @return array<string, mixed> */
    public function document(FrontOfficeVisit $visit): array
    {
        return $visit->only(['id', 'gate_pass_number', 'purpose_code', 'allowed_areas', 'status', 'expected_at', 'checked_in_at', 'checked_out_at', 'retention_expires_at']);
    }
}
