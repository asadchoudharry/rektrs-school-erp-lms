<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecidePrivacyRightsRequest
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $requestId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.security.privacy.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $requestId, $input): object {
            $request = DB::table('privacy_rights_requests')
                ->where('tenant_id', $tenantId)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->first();
            abort_unless($request, 404);
            if (in_array($request->status, ['approved', 'rejected'], true)) {
                return $request;
            }
            if ($request->status !== 'pending_review') {
                throw ValidationException::withMessages(['status' => 'Only a pending privacy request can be decided.']);
            }

            $actorHash = SecurityEvidence::actorHash($actor);
            if ($request->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'decision' => 'Privacy request and decision require different actors.',
                ]);
            }
            $status = $input['decision'] === 'approve' ? 'approved' : 'rejected';
            DB::table('privacy_rights_requests')->where('id', $requestId)->update([
                'status' => $status,
                'decided_by_hash' => $actorHash,
                'decision_evidence_checksum' => $input['decision_evidence_checksum'],
                'decided_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.privacy.rights_request.decided',
                'privacy_rights_request',
                $requestId,
                ['status' => $status, 'decision_evidence_checksum' => $input['decision_evidence_checksum']],
                ['status' => 'pending_review'],
            );

            return DB::table('privacy_rights_requests')->where('id', $requestId)->first();
        }, attempts: 3);
    }
}
