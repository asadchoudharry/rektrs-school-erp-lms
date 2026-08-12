<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Intelligence\Models\VerifiableCredential;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class IssueVerifiableCredential
{
    /** @param array<string, mixed> $input
     * @return array{credential:VerifiableCredential,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('credentials.issue');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $input, $context, $institutionId): array {
            if ((string) $input['requested_by'] === (string) $actor->getKey()) {
                throw ValidationException::withMessages(['requested_by' => 'Maker-checker requires a different credential issuer.']);
            }

            $existing = VerifiableCredential::query()->where('credential_key', $input['credential_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->proof_checksum, $input['proof_checksum'])) {
                    throw ValidationException::withMessages(['credential_key' => 'Credential identity was replayed with different proof evidence.']);
                }

                return ['credential' => $existing, 'replayed' => true];
            }

            return [
                'credential' => VerifiableCredential::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    ...$input,
                    'status' => 'issued',
                    'issued_by' => $actor->getKey(),
                    'issued_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
