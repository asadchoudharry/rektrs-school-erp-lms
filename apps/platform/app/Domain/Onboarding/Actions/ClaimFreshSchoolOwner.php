<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Support\CredentialPolicy;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantInvitation;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Onboarding\Support\FreshSchoolOwnerIdentity;
use App\Domain\Onboarding\Support\OnboardingSteps;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ClaimFreshSchoolOwner
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CredentialPolicy $credentialPolicy,
    ) {}

    /** @param array{invitation_id:string,email:string,name:string,password:string,invitation_token:string} $input
     * @return array{membership_id:string,status:string}
     */
    public function handle(string $tenantId, array $input): array
    {
        abort_unless($tenantId === $this->context->tenantId(), 404);
        $email = Str::lower(trim($input['email']));
        $name = trim($input['name']);

        return DB::transaction(function () use ($tenantId, $input, $email, $name): array {
            $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)
                ->lockForUpdate()->firstOrFail();
            if (
                $run->data_setup_mode !== 'fresh_start'
                || ! in_array($run->status, ['in_progress', 'ready_for_activation'], true)
            ) {
                throw ValidationException::withMessages(['invitation' => 'This fresh school cannot accept an owner claim.']);
            }

            $invitation = TenantInvitation::query()->whereKey($input['invitation_id'])
                ->lockForUpdate()->firstOrFail();
            $expiresAt = $invitation->getAttribute('expires_at');
            if (
                $invitation->role_key !== 'tenant_owner'
                || $invitation->getAttribute('permissions') !== ['*']
                || ! $invitation->mfa_required
                || $invitation->status !== 'pending'
                || ! $expiresAt instanceof DateTimeInterface
                || $expiresAt->getTimestamp() <= time()
                || ! hash_equals($invitation->token_hash, hash('sha256', $input['invitation_token']))
                || ! hash_equals($invitation->recipient_email_hash, hash('sha256', $email))
            ) {
                throw ValidationException::withMessages(['invitation' => 'Owner claim details are invalid or no longer available.']);
            }

            $ownerHash = FreshSchoolOwnerIdentity::provisionedOwnerEmailHash($tenantId);
            if ($ownerHash === null || ! hash_equals($ownerHash, hash('sha256', $email))) {
                throw ValidationException::withMessages(['invitation' => 'Owner claim does not match school provisioning.']);
            }
            if (DB::table('tenant_onboarding_steps')->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', 'owner_identity')->exists()) {
                throw ValidationException::withMessages(['invitation' => 'An owner identity is already claimed.']);
            }

            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($user !== null) {
                if (
                    $user->isPlatformIdentity() || $user->email_verified_at === null
                    || ($user->status ?? 'active') !== 'active'
                    || ! Hash::check($input['password'], $user->password)
                ) {
                    throw ValidationException::withMessages(['invitation' => 'Owner account verification failed.']);
                }
            } else {
                $this->credentialPolicy->validate($input['password'], $name, $email);
                // The single-use 256-bit owner handoff is the verification factor.
                // It must have been delivered to the provisioned email owner securely;
                // real mail-provider delivery remains a distinct operational gate.
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $input['password'],
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'credentials_changed_at' => now(),
                ]);
            }

            if (TenantMembership::query()->where('user_id', $user->getKey())->exists()) {
                throw ValidationException::withMessages(['invitation' => 'A school membership already exists for this owner.']);
            }
            $membership = TenantMembership::query()->create([
                'user_id' => $user->getKey(),
                'role_key' => 'tenant_owner',
                'permissions' => ['*'],
                'status' => 'pending_mfa',
                'invited_at' => $invitation->created_at,
                'accepted_at' => now(),
                'mfa_required_at' => now(),
                'mfa_verified_at' => null,
            ]);
            $invitation->forceFill([
                'status' => 'accepted',
                'accepted_user_id' => $user->getKey(),
                'accepted_at' => now(),
            ])->save();

            $stepId = (string) Str::uuid7();
            $checksum = FreshSchoolOwnerIdentity::checksum($tenantId, $invitation->getKey(), $user->getKey());
            DB::table('tenant_onboarding_steps')->insert([
                'id' => $stepId,
                'tenant_id' => $tenantId,
                'tenant_onboarding_run_id' => $run->id,
                'step_key' => 'owner_identity',
                'status' => 'completed',
                'evidence_checksum' => $checksum,
                'evidence_summary' => json_encode(['source' => 'claimed_owner_account', 'mfa' => 'required_after_activation'], JSON_THROW_ON_ERROR),
                'completed_by_hash' => hash('sha256', $tenantId.':'.$user->getKey()),
                'completed_at' => now(),
                'created_at' => now(),
            ]);

            $completed = DB::table('tenant_onboarding_steps')->where('tenant_onboarding_run_id', $run->id)
                ->where('status', 'completed')->count();
            DB::table('tenant_onboarding_runs')->where('id', $run->id)->update([
                'completed_step_count' => $completed,
                'status' => $completed === count(OnboardingSteps::FRESH_START) ? 'ready_for_activation' : 'in_progress',
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $user->getKey(),
                'action' => 'platform.fresh_owner.claimed',
                'aggregate_type' => 'tenant_membership',
                'aggregate_id' => $membership->getKey(),
                'after' => ['role_key' => 'tenant_owner', 'status' => 'pending_mfa'],
                'metadata' => ['invitation_id' => $invitation->getKey(), 'owner_step_checksum' => $checksum],
                'occurred_at' => now(),
            ]);

            return ['membership_id' => (string) $membership->getKey(), 'status' => 'pending_mfa'];
        }, attempts: 3);
    }
}
