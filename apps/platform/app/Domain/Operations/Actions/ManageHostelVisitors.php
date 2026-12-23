<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\HostelAllocation;
use App\Domain\Operations\Models\HostelRoom;
use App\Domain\Operations\Models\HostelVisitor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageHostelVisitors
{
    /** @return Builder<HostelAllocation> */
    private function allocations(): Builder
    {
        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        $campus = $context->campusId();
        abort_unless(is_string($institution) && is_string($campus), 422, 'School context is required.');
        $rooms = HostelRoom::query()->where('institution_id', $institution)->where('campus_id', $campus)->select('id');

        return HostelAllocation::query()->whereIn('hostel_room_id', $rooms);
    }

    /** @return Builder<HostelVisitor> */
    private function scoped(): Builder
    {
        return HostelVisitor::query()->whereIn('hostel_allocation_id', $this->allocations()->select('id'));
    }

    /** @return Builder<HostelVisitor> */
    public function visitors(User $actor): Builder
    {
        Gate::forUser($actor)->authorize('operations.hostel.visitors.read');

        return $this->scoped()->where('retention_expires_at', '>', now());
    }

    private function requireActive(HostelAllocation $allocation): void
    {
        if (! in_array($allocation->status, ['approved', 'checked_in'], true) || $allocation->check_out_at !== null) {
            throw ValidationException::withMessages(['hostel_allocation_id' => 'An active resident allocation is required.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{visitor:HostelVisitor,replayed:bool}
     */
    public function register(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.hostel.visitors.register');
        $context = app(TenantContext::class);
        $payload = [
            'hostel_allocation_id' => $input['hostel_allocation_id'],
            'visitor_name' => $input['visitor_name'],
            'contact_number' => $input['contact_number'] ?? null,
            'purpose' => $input['purpose'],
            'expected_at' => Carbon::parse($input['expected_at'])->utc()->toIso8601String(),
            'retention_expires_at' => Carbon::parse($input['retention_expires_at'])->utc()->toIso8601String(),
            'recorded_by' => $actor->getKey(),
        ];
        $checksum = hash_hmac('sha256', json_encode([$context->tenantId(), $context->institutionId(), $context->campusId(), $payload], JSON_THROW_ON_ERROR), (string) config('app.key'));

        return DB::transaction(function () use ($actor, $context, $input, $payload, $checksum): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$context->tenantId().':hostel-visitor:'.$input['visit_key']]);
            $allocation = $this->allocations()->lockForUpdate()->findOrFail($input['hostel_allocation_id']);
            $existing = HostelVisitor::query()->where('visit_key', $input['visit_key'])->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_checksum, $checksum) || Carbon::parse($existing->retention_expires_at)->isPast()) {
                    throw ValidationException::withMessages(['visit_key' => 'Visitor replay is unavailable or does not match the original request.']);
                }

                return ['visitor' => $existing, 'replayed' => true];
            }
            $this->requireActive($allocation);
            $visitor = HostelVisitor::query()->create([
                ...$payload,
                'visit_key' => $input['visit_key'],
                'request_checksum' => $checksum,
                'status' => 'expected',
            ]);
            $this->audit($actor, (string) $visitor->getKey(), 'registered', 'expected', null);

            return ['visitor' => $visitor, 'replayed' => false];
        }, attempts: 3);
    }

    public function transition(User $actor, string $id, string $status, string $checksum): HostelVisitor
    {
        Gate::forUser($actor)->authorize('operations.hostel.visitors.transition');

        return DB::transaction(function () use ($actor, $id, $status, $checksum): HostelVisitor {
            $visitor = $this->scoped()->lockForUpdate()->findOrFail($id);
            if ($visitor->status === $status) {
                $matches = AuditEvent::query()->where('tenant_id', app(TenantContext::class)->tenantId())
                    ->where('aggregate_type', 'hostel_visitor')->where('aggregate_id', $id)
                    ->where('action', 'operations.hostel.visitor_'.$status)->where('actor_id', $actor->getKey())
                    ->where('metadata->evidence_checksum', $checksum)->exists();
                if ($matches) {
                    return $visitor;
                }
                throw ValidationException::withMessages(['to_status' => 'Visitor transition replay does not match the original actor or evidence.']);
            }
            $allowed = match ($visitor->status) {
                'expected' => ['checked_in', 'cancelled'],
                'checked_in' => ['checked_out'],
                default => [],
            };
            if (! in_array($status, $allowed, true)) {
                throw ValidationException::withMessages(['to_status' => 'Invalid hostel visitor transition.']);
            }
            if ($status === 'checked_in') {
                $this->requireActive($this->allocations()->lockForUpdate()->findOrFail($visitor->hostel_allocation_id));
                if (Carbon::parse($visitor->retention_expires_at)->isPast()) {
                    throw ValidationException::withMessages(['to_status' => 'Expired visitor registration cannot be admitted.']);
                }
            }
            $visitor->update([
                'status' => $status,
                'checked_in_at' => $status === 'checked_in' ? now() : $visitor->checked_in_at,
                'checked_out_at' => $status === 'checked_out' ? now() : null,
            ]);
            $this->audit($actor, $id, $status, $status, $checksum);

            return $visitor->refresh();
        }, attempts: 3);
    }

    private function audit(User $actor, string $id, string $event, string $status, ?string $checksum): void
    {
        AuditEvent::query()->create([
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'actor_id' => $actor->getKey(),
            'action' => 'operations.hostel.visitor_'.$event,
            'aggregate_type' => 'hostel_visitor',
            'aggregate_id' => $id,
            'after' => ['status' => $status],
            'metadata' => $checksum === null ? [] : ['evidence_checksum' => $checksum],
            'occurred_at' => now(),
        ]);
    }
}
