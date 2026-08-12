<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\MfaEnrollment;
use App\Domain\Identity\Models\MfaRecoveryEvent;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecoverMfaAccess
{
    public function handle(User $actor, MfaEnrollment $enrollment, string $recoveryKey, string $plainCode): MfaRecoveryEvent
    {
        if ($enrollment->user_id !== $actor->getKey() || $enrollment->status !== 'verified') {
            throw ValidationException::withMessages(['enrollment' => 'A verified MFA enrollment owned by this identity is required.']);
        }

        return DB::transaction(function () use ($actor, $enrollment, $recoveryKey, $plainCode): MfaRecoveryEvent {
            $existing = MfaRecoveryEvent::query()->where('recovery_key', $recoveryKey)->first();
            if ($existing) {
                if (
                    $existing->mfa_enrollment_id !== $enrollment->getKey()
                    || $existing->actor_hash !== IdentityEvidence::actorHash($actor)
                ) {
                    throw ValidationException::withMessages([
                        'recovery_key' => 'Recovery key was replayed for another enrollment or actor.',
                    ]);
                }

                return $existing;
            }

            $codeHash = hash('sha256', strtoupper($plainCode));
            $hashes = $enrollment->recovery_code_hashes ?? [];
            $index = array_search($codeHash, $hashes, true);
            if ($index === false) {
                throw ValidationException::withMessages(['recovery_code' => 'Recovery code is invalid or already consumed.']);
            }

            unset($hashes[$index]);
            $enrollment->forceFill([
                'recovery_code_hashes' => array_values($hashes),
                'last_recovered_at' => now(),
            ])->save();

            TenantMembership::query()->where('user_id', $actor->getKey())->update([
                'status' => 'active',
                'mfa_verified_at' => now(),
            ]);

            return MfaRecoveryEvent::query()->create([
                'mfa_enrollment_id' => $enrollment->getKey(),
                'recovery_key' => $recoveryKey,
                'recovery_code_hash' => $codeHash,
                'actor_hash' => IdentityEvidence::actorHash($actor),
                'result' => 'consumed',
                'occurred_at' => now(),
            ]);
        }, attempts: 3);
    }
}
