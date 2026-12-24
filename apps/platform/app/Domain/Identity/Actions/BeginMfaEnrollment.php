<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Contracts\MfaChallengeBroker;
use App\Domain\Identity\Models\MfaEnrollment;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BeginMfaEnrollment
{
    public function __construct(private readonly MfaChallengeBroker $broker) {}

    /** @return array{enrollment:MfaEnrollment,activation_payload:string} */
    public function handle(User $actor, string $method): array
    {
        return DB::transaction(function () use ($actor, $method): array {
            // Lock in the same order as VerifyMfaEnrollment: membership first.
            // Prevent concurrent enrollments from silently replacing each other's secrets.
            $membership = TenantMembership::query()
                ->where('user_id', $actor->getKey())->lockForUpdate()->first();
            if (! $membership || ! in_array($membership->status, ['active', 'pending_mfa'], true)) {
                throw ValidationException::withMessages(['membership' => 'An accepted tenant membership is required.']);
            }

            $enrollment = MfaEnrollment::query()
                ->where('user_id', $actor->getKey())
                ->where('method', $method)
                ->lockForUpdate()->first();

            if ($enrollment?->status === 'verified') {
                throw ValidationException::withMessages([
                    'method' => 'A verified authenticator cannot be replaced without an approved recovery process.',
                ]);
            }

            $challenge = $this->broker->begin($actor, $method);
            $attributes = [
                'secret_reference' => $challenge['secret_reference'],
                'challenge_checksum' => $challenge['challenge_checksum'],
                'recovery_code_hashes' => [],
                'status' => 'pending',
                'verified_at' => null,
                'revoked_at' => null,
            ];

            if ($enrollment === null) {
                $enrollment = MfaEnrollment::query()->create([
                    'user_id' => $actor->getKey(),
                    'method' => $method,
                    ...$attributes,
                ]);
            } else {
                $enrollment->forceFill($attributes)->save();
            }

            return ['enrollment' => $enrollment, 'activation_payload' => $challenge['activation_payload']];
        }, attempts: 3);
    }
}
