<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Contracts\DomainOwnershipVerifier;
use App\Domain\Identity\Models\TenantDomain;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class VerifyTenantDomain
{
    public function __construct(private readonly DomainOwnershipVerifier $verifier) {}

    public function handle(User $actor, TenantDomain $domain, string $plainToken): TenantDomain
    {
        Gate::forUser($actor)->authorize('identity.domains.manage');

        if (
            $domain->status !== 'pending_dns'
            || $domain->verification_expires_at->isPast()
            || ! hash_equals($domain->verification_token_hash, hash('sha256', $plainToken))
        ) {
            throw ValidationException::withMessages(['verification_token' => 'Domain verification token is invalid or expired.']);
        }

        $result = $this->verifier->verifyTxtRecord($domain->hostname, $plainToken);
        if (! $result['verified']) {
            throw ValidationException::withMessages(['hostname' => 'Required DNS ownership evidence is not visible yet.']);
        }

        $domain->forceFill([
            'dns_evidence_checksum' => $result['evidence_checksum'],
            'status' => 'verified',
            'certificate_status' => 'pending_issuance',
            'verified_at' => now(),
        ])->save();

        return $domain;
    }
}
