<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReleaseTenantLegalHold
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $holdId, string $releaseChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $holdId, $releaseChecksum): object {
            $hold = DB::table('tenant_legal_holds')
                ->where('id', $holdId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            abort_unless($hold, 404);
            if ($hold->status === 'released') {
                return $hold;
            }
            if ($hold->status !== 'active') {
                throw ValidationException::withMessages(['status' => 'Only an active legal hold can be released.']);
            }
            $actorHash = DataLifecycleEvidence::actorHash($actor);
            if ($actorHash === $hold->placed_by_hash) {
                throw ValidationException::withMessages([
                    'approval' => 'Legal-hold placement and release require different actors.',
                ]);
            }

            DB::table('tenant_legal_holds')->where('id', $holdId)->update([
                'status' => 'released',
                'released_by_hash' => $actorHash,
                'release_evidence_checksum' => $releaseChecksum,
                'released_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.legal_hold.released',
                'aggregate_type' => 'tenant_legal_hold',
                'aggregate_id' => $holdId,
                'before' => ['status' => 'active'],
                'after' => ['status' => 'released', 'release_evidence_checksum' => $releaseChecksum],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_legal_holds')->where('id', $holdId)->first();
        }, attempts: 3);
    }
}
