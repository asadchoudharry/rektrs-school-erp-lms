<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\TenantDomain;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterTenantDomain
{
    /**
     * @param  array{domain_key:string,hostname:string}  $input
     * @return array{domain:TenantDomain,verification_token:?string,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('identity.domains.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $existing = TenantDomain::query()->where('domain_key', $input['domain_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->hostname !== strtolower(rtrim($input['hostname'], '.'))) {
                    throw ValidationException::withMessages([
                        'domain_key' => 'Domain key was replayed with a different hostname.',
                    ]);
                }

                return ['domain' => $existing, 'verification_token' => null, 'replayed' => true];
            }

            $plainToken = 'school-verification='.bin2hex(random_bytes(24));
            $domain = TenantDomain::query()->create([
                'domain_key' => $input['domain_key'],
                'hostname' => strtolower(rtrim($input['hostname'], '.')),
                'verification_token_hash' => hash('sha256', $plainToken),
                'status' => 'pending_dns',
                'certificate_status' => 'not_requested',
                'requested_by_hash' => IdentityEvidence::actorHash($actor),
                'verification_expires_at' => now()->addHours(24),
            ]);

            return ['domain' => $domain, 'verification_token' => $plainToken, 'replayed' => false];
        }, attempts: 3);
    }
}
