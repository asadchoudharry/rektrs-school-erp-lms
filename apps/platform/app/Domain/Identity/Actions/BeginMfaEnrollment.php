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
        $membership = TenantMembership::query()->where('user_id', $actor->getKey())->first();
        if (! $membership || ! in_array($membership->status, ['active', 'pending_mfa'], true)) {
            throw ValidationException::withMessages(['membership' => 'An accepted tenant membership is required.']);
        }

        $challenge = $this->broker->begin($actor, $method);

        return DB::transaction(function () use ($actor, $method, $challenge): array {
            $enrollment = MfaEnrollment::query()->updateOrCreate(
                ['user_id' => $actor->getKey(), 'method' => $method],
                [
                    'secret_reference' => $challenge['secret_reference'],
                    'challenge_checksum' => $challenge['challenge_checksum'],
                    'recovery_code_hashes' => [],
                    'status' => 'pending',
                    'verified_at' => null,
                    'revoked_at' => null,
                ],
            );

            return ['enrollment' => $enrollment, 'activation_payload' => $challenge['activation_payload']];
        }, attempts: 3);
    }
}
