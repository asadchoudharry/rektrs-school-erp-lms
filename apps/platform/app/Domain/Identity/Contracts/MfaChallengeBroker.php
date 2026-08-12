<?php

namespace App\Domain\Identity\Contracts;

use App\Domain\Identity\Models\MfaEnrollment;
use App\Models\User;

interface MfaChallengeBroker
{
    /** @return array{secret_reference:string,challenge_checksum:string,activation_payload:string} */
    public function begin(User $user, string $method): array;

    public function verify(MfaEnrollment $enrollment, string $challengeResponse): bool;
}
