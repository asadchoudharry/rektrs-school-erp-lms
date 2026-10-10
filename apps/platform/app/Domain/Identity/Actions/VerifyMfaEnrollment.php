<?php

namespace App\Domain\Identity\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Contracts\MfaChallengeBroker;
use App\Domain\Identity\Models\MfaEnrollment;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VerifyMfaEnrollment
{
    public function __construct(private readonly MfaChallengeBroker $broker) {}

    /** @return array{enrollment:MfaEnrollment,recovery_codes:list<string>,replayed:bool} */
    public function handle(User $actor, MfaEnrollment $enrollment, string $challengeResponse): array
    {
        return DB::transaction(function () use ($actor, $enrollment, $challengeResponse): array {
            $membership = TenantMembership::query()
                ->where('user_id', $actor->getKey())
                ->lockForUpdate()->firstOrFail();
            if (! in_array($membership->status, ['active', 'pending_mfa'], true)) {
                throw ValidationException::withMessages(['membership' => 'An accepted tenant membership is required.']);
            }

            $locked = MfaEnrollment::query()->whereKey($enrollment->getKey())
                ->lockForUpdate()->firstOrFail();
            if ($locked->user_id !== $actor->getKey()) {
                throw ValidationException::withMessages(['enrollment' => 'MFA enrollment belongs to another identity.']);
            }

            if ($locked->status === 'verified') {
                return ['enrollment' => $locked, 'recovery_codes' => [], 'replayed' => true];
            }

            if ($locked->status !== 'pending' || ! $this->broker->verify($locked, $challengeResponse)) {
                throw ValidationException::withMessages(['challenge_response' => 'MFA verification failed.']);
            }

            $recoveryCodes = array_map(
                static fn (): string => strtoupper(bin2hex(random_bytes(8))),
                range(1, 10),
            );
            $recoveryHashes = array_map(
                static fn (string $code): string => hash('sha256', $code),
                $recoveryCodes,
            );

            $locked->forceFill([
                'recovery_code_hashes' => $recoveryHashes,
                'status' => 'verified',
                'verified_at' => now(),
            ])->save();

            $membership->forceFill(['status' => 'active', 'mfa_verified_at' => now()])->save();

            AuditEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'identity.mfa.verified',
                'aggregate_type' => 'mfa_enrollment',
                'aggregate_id' => $locked->getKey(),
                'after' => ['method' => $locked->method, 'status' => 'verified'],
                'metadata' => ['recovery_set_checksum' => hash('sha256', implode(':', $recoveryHashes))],
                'occurred_at' => now(),
            ]);

            return ['enrollment' => $locked, 'recovery_codes' => $recoveryCodes, 'replayed' => false];
        }, attempts: 3);
    }
}
