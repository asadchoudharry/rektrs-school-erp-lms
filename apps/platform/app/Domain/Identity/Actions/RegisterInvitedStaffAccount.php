<?php

namespace App\Domain\Identity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Support\CredentialPolicy;
use App\Domain\Identity\Models\TenantInvitation;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Models\TenantRole;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RegisterInvitedStaffAccount
{
    private readonly TenantContext $context;

    private readonly CredentialPolicy $credentials;

    private readonly AcceptTenantInvitation $accept;

    public function __construct(
        TenantContext $context,
        CredentialPolicy $credentials,
        AcceptTenantInvitation $accept,
    ) {
        $this->context = $context;
        $this->credentials = $credentials;
        $this->accept = $accept;
    }

    /** @param  array{invitation_id:string,invitation_token:string,email:string} $input */
    public function sendProof(array $input): void
    {
        $email = Str::lower(trim($input['email']));
        $invitation = $this->eligibleInvitation($input['invitation_id'], $input['invitation_token'], $email);
        $proof = Crypt::encryptString(json_encode([
            'purpose' => 'staff-registration',
            'tenant' => $this->context->tenantId(),
            'invitation' => $invitation->getKey(),
            'recipient' => hash('sha256', $email),
            'expires' => now()->addMinutes(15)->timestamp,
        ], JSON_THROW_ON_ERROR));

        // Never send verification secrets to a logging or test-only transport in production.
        abort_unless(config('mail.default') === 'smtp', 503, 'Recipient verification delivery is unavailable.');

        Mail::raw('Your staff account verification code: '.$proof, function ($message) use ($email): void {
            $message->to($email)->subject('School staff account verification');
        });
    }

    /**
     * @param  array{invitation_id:string,invitation_token:string,email:string,name:string,password:string,email_proof:string}  $input
     * @return array{membership:TenantMembership,replayed:bool}
     */
    public function handle(array $input): array
    {
        $email = Str::lower(trim($input['email']));
        $name = trim($input['name']);

        return DB::transaction(function () use ($input, $email, $name): array {
            $invitation = $this->eligibleInvitation($input['invitation_id'], $input['invitation_token'], $email);
            $this->verifyProof($input['email_proof'], $invitation, $email);

            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['staff-email:'.$email]);
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            // This endpoint creates new identities only. Existing identities must use
            // authenticated acceptance; never reset their credentials or bypass lockout.
            if ($user !== null) {
                throw $this->invalid();
            }

            $this->credentials->validate($input['password'], $name, $email);
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $input['password'],
                'status' => 'active',
                'email_verified_at' => now(),
                'credentials_changed_at' => now(),
            ]);

            return $this->accept->handle($user, $invitation, $input['invitation_token']);
        }, attempts: 3);
    }

    /**
     * @param  array{invitation_id:string,invitation_token:string,email:string,password:string,email_proof:string}  $input
     * @return array{membership:TenantMembership,replayed:bool}
     */
    public function acceptExisting(array $input): array
    {
        $email = Str::lower(trim($input['email']));

        $result = DB::transaction(function () use ($input, $email): ?array {
            $invitation = $this->eligibleInvitation($input['invitation_id'], $input['invitation_token'], $email);
            $this->verifyProof($input['email_proof'], $invitation, $email);
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['staff-email:'.$email]);
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $validPassword = Hash::check($input['password'], $user === null
                ? (string) config('auth.dummy_password_hash')
                : $user->password);

            if ($user === null || $user->isPlatformIdentity() || $user->status !== 'active' || $user->email_verified_at === null) {
                return null;
            }

            $lockedUntil = $user->getRawOriginal('locked_until');
            if ($lockedUntil !== null && CarbonImmutable::parse((string) $lockedUntil)->isFuture()) {
                return null;
            }

            if (! $validPassword) {
                $attempts = min(65_535, ((int) $user->failed_authentication_count) + 1);
                $user->forceFill([
                    'failed_authentication_count' => $attempts,
                    'locked_until' => $attempts >= 10 ? now()->addMinutes(15) : $user->locked_until,
                ])->save();

                return null;
            }

            // Acceptance is not login: preserve existing credentials, lockout history,
            // profile and all other school memberships. No token is issued here.
            return $this->accept->handle($user, $invitation, $input['invitation_token']);
        }, attempts: 3);

        if ($result === null) {
            throw $this->invalid();
        }

        return $result;
    }

    private function eligibleInvitation(string $id, string $token, string $email): TenantInvitation
    {
        $invitation = TenantInvitation::query()->whereKey($id)->lockForUpdate()->first();
        if ($invitation === null) {
            throw $this->invalid();
        }

        $valid = $invitation->status === 'pending'
            && CarbonImmutable::parse($invitation->getRawOriginal('expires_at'))->isFuture()
            && hash_equals($invitation->token_hash, hash('sha256', $token))
            && hash_equals($invitation->recipient_email_hash, hash('sha256', $email))
            && $invitation->role_key !== 'tenant_owner';

        if (! $valid) {
            throw $this->invalid();
        }

        $role = TenantRole::query()->where('role_key', $invitation->role_key)
            ->where('status', 'active')->lockForUpdate()->first();
        // Read the Eloquent cast explicitly: permission lists are JSON arrays,
        // not scalar attributes inferred from the database column type.
        $permissions = $this->permissionList($invitation->getAttribute('permissions'));
        if ($role === null) {
            throw $this->invalid();
        }

        $requiresMfa = $role->is_privileged || IdentityEvidence::isPrivileged($invitation->role_key, $permissions);
        $validRole = ! in_array('*', $permissions, true)
            && $this->permissionList($role->getAttribute('permissions')) === $permissions
            && (! $requiresMfa || $invitation->mfa_required);

        if (! $validRole) {
            throw $this->invalid();
        }

        // Revalidate the original inviter's active, current authority using
        // the tenant-bound actor hash already stored on the invitation.
        $inviter = TenantMembership::query()->where('status', 'active')
            ->whereRaw("encode(sha256(convert_to(tenant_id::text || ':' || user_id::text, 'UTF8')), 'hex') = ?", [$invitation->invited_by_hash])
            ->lockForUpdate()->first();
        if ($inviter === null || ($inviter->mfa_required_at !== null && $inviter->mfa_verified_at === null)) {
            throw $this->invalid();
        }
        $authority = $this->permissionList($inviter->getAttribute('permissions'));
        $canDelegate = in_array('*', $authority, true)
            || (in_array('identity.invitations.manage', $authority, true) && array_diff($permissions, $authority) === []);

        if (! $canDelegate) {
            throw $this->invalid();
        }

        return $invitation;
    }

    private function verifyProof(string $proof, TenantInvitation $invitation, string $email): void
    {
        try {
            $claims = json_decode(Crypt::decryptString($proof), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw $this->invalid();
        }

        if (! is_array($claims)) {
            throw $this->invalid();
        }

        $valid = ($claims['purpose'] ?? null) === 'staff-registration'
            && ($claims['tenant'] ?? null) === $this->context->tenantId()
            && ($claims['invitation'] ?? null) === $invitation->getKey()
            && ($claims['recipient'] ?? null) === hash('sha256', $email)
            && is_int($claims['expires'] ?? null)
            && $claims['expires'] > now()->timestamp;

        if (! $valid) {
            throw $this->invalid();
        }
    }

    /** @return non-empty-list<string> */
    private function permissionList(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            throw $this->invalid();
        }

        $permissions = [];
        foreach ($value as $permission) {
            if (! is_string($permission) || $permission === '') {
                throw $this->invalid();
            }
            $permissions[] = $permission;
        }

        return $permissions;
    }

    private function invalid(): ValidationException
    {
        return ValidationException::withMessages(['invitation' => 'Staff registration proof or account eligibility is invalid.']);
    }
}
