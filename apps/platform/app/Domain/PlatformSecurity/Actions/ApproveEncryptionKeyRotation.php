<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveEncryptionKeyRotation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $requestId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.security.keys.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $requestId, $approvalChecksum): object {
            $request = DB::table('security_key_rotation_requests')
                ->where('tenant_id', $tenantId)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->first();
            abort_unless($request, 404);
            if ($request->status === 'approved_for_execution') {
                return $request;
            }
            if ($request->status !== 'pending_approval' || now()->greaterThanOrEqualTo($request->expires_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Only an unexpired pending key rotation can be approved.',
                ]);
            }

            $actorHash = SecurityEvidence::actorHash($actor);
            if ($request->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Key-rotation request and approval require different actors.',
                ]);
            }
            DB::table('security_key_rotation_requests')->where('id', $requestId)->update([
                'status' => 'approved_for_execution',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.key_rotation.approved',
                'security_key_rotation_request',
                $requestId,
                ['status' => 'approved_for_execution', 'approval_evidence_checksum' => $approvalChecksum],
                ['status' => 'pending_approval'],
            );

            return DB::table('security_key_rotation_requests')->where('id', $requestId)->first();
        }, attempts: 3);
    }
}
