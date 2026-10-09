<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class FreshSchoolOwnerIdentity
{
    /**
     * Read the immutable provisioning audit's configured recipient, not a
     * caller-supplied email. PostgreSQL's JSONB raw representation is decoded
     * explicitly to avoid relying on dynamic Eloquent attribute typing.
     */
    public static function provisionedOwnerEmailHash(string $tenantId): ?string
    {
        $raw = DB::table('audit_events')
            ->where('tenant_id', $tenantId)
            ->where('action', 'platform.tenant.provisioned')
            ->orderBy('occurred_at')
            ->value('metadata');

        $metadata = is_string($raw) ? json_decode($raw, true) : $raw;
        $hash = is_array($metadata) ? ($metadata['owner_invitation_email_hash'] ?? null) : null;

        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/', $hash) === 1
            ? $hash
            : null;
    }

    public static function checksum(string $tenantId, string $invitationId, string $userId): string
    {
        return hash('sha256', json_encode([
            'tenant_id' => $tenantId,
            'invitation_id' => $invitationId,
            'owner_user_id' => $userId,
            'verification' => 'claimed_invitation_pending_mfa',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Only an actual account, matching accepted invitation and tenant membership
     * may satisfy owner_identity. Reviewed arbitrary hashes are not sufficient.
     * This method requires the selected tenant's forced-RLS scope.
     */
    public static function claimed(object $run): bool
    {
        if ($run->data_setup_mode !== 'fresh_start') {
            return false;
        }

        $step = DB::table('tenant_onboarding_steps')
            ->where('tenant_id', $run->tenant_id)
            ->where('tenant_onboarding_run_id', $run->id)
            ->where('step_key', 'owner_identity')
            ->where('status', 'completed')
            ->first();

        if ($step === null) {
            return false;
        }

        $candidates = DB::table('tenant_invitations')
            ->join('tenant_memberships', function (JoinClause $join): void {
                $join->on('tenant_memberships.tenant_id', '=', 'tenant_invitations.tenant_id')
                    ->on('tenant_memberships.user_id', '=', 'tenant_invitations.accepted_user_id');
            })
            ->join('users', 'users.id', '=', 'tenant_memberships.user_id')
            ->where('tenant_invitations.tenant_id', $run->tenant_id)
            ->where('tenant_invitations.role_key', 'tenant_owner')
            ->where('tenant_invitations.status', 'accepted')
            ->where('tenant_memberships.role_key', 'tenant_owner')
            ->whereIn('tenant_memberships.status', ['pending_mfa', 'active'])
            ->whereNotNull('tenant_memberships.mfa_required_at')
            ->whereNotNull('users.email_verified_at')
            ->where('users.status', 'active')
            ->select(['tenant_invitations.id as invitation_id', 'users.id as owner_user_id'])
            ->get();

        foreach ($candidates as $candidate) {
            if (hash_equals(
                (string) $step->evidence_checksum,
                self::checksum((string) $run->tenant_id, (string) $candidate->invitation_id, (string) $candidate->owner_user_id),
            )) {
                return true;
            }
        }

        return false;
    }
}
