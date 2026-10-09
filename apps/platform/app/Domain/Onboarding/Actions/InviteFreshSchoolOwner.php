<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantInvitation;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InviteFreshSchoolOwner
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array{invitation_key:string,email:string,expires_at:string} $input
     * @return array{invitation:TenantInvitation,invitation_token:?string,replayed:bool}
     */
    public function handle(User $actor, string $tenantId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.manage');
        abort_unless($tenantId === $this->context->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $run = DB::table('tenant_onboarding_runs')
                ->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
            if ($run->data_setup_mode !== 'fresh_start' || $run->status === 'activated') {
                throw ValidationException::withMessages(['invitation' => 'Owner invitations require an onboarding fresh school.']);
            }

            // An operator cannot silently redirect a school's provisioned owner.
            $provisioning = AuditEvent::query()->where('tenant_id', $tenantId)
                ->where('action', 'platform.tenant.provisioned')->first();
            $expectedHash = $provisioning?->metadata['owner_invitation_email_hash'] ?? null;
            $recipientHash = hash('sha256', Str::lower(trim($input['email'])));
            if (! is_string($expectedHash) || ! hash_equals($expectedHash, $recipientHash)) {
                throw ValidationException::withMessages(['email' => 'The recipient must match the owner established at school provisioning.']);
            }

            $existing = TenantInvitation::query()->where('invitation_key', $input['invitation_key'])
                ->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals($existing->recipient_email_hash, $recipientHash)
                    || $existing->role_key !== 'tenant_owner'
                    || $existing->permissions !== ['*']) {
                    throw ValidationException::withMessages(['invitation_key' => 'The invitation key was replayed with different authority.']);
                }

                return ['invitation' => $existing, 'invitation_token' => null, 'replayed' => true];
            }

            if (TenantInvitation::query()->where('role_key', 'tenant_owner')
                ->where(function ($query): void {
                    $query->where('status', 'accepted')
                        ->orWhere(function ($pending): void {
                            $pending->where('status', 'pending')->where('expires_at', '>', now());
                        });
                })->exists()) {
                throw ValidationException::withMessages(['invitation' => 'An unexpired or claimed school owner invitation already exists.']);
            }

            if (DB::table('tenant_onboarding_steps')->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', 'owner_identity')->exists()) {
                throw ValidationException::withMessages(['invitation' => 'School owner identity is already locked.']);
            }

            $token = bin2hex(random_bytes(32));
            $invitation = TenantInvitation::query()->create([
                'invitation_key' => $input['invitation_key'],
                'recipient_email_hash' => $recipientHash,
                'token_hash' => hash('sha256', $token),
                'role_key' => 'tenant_owner',
                'permissions' => ['*'],
                'status' => 'pending',
                'invited_by_hash' => OnboardingEvidence::actorHash($actor),
                'mfa_required' => true,
                'expires_at' => $input['expires_at'],
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.fresh_owner.invited',
                'aggregate_type' => 'tenant_invitation',
                'aggregate_id' => $invitation->getKey(),
                'after' => ['role_key' => 'tenant_owner', 'status' => 'pending', 'mfa_required' => true],
                'metadata' => ['recipient_email_hash' => $recipientHash],
                'occurred_at' => now(),
            ]);

            // The token is not persisted in plaintext and cannot be retrieved on replay.
            // The authorized operator must hand it to the intended owner through a verified channel.
            return ['invitation' => $invitation, 'invitation_token' => $token, 'replayed' => false];
        }, attempts: 3);
    }
}
