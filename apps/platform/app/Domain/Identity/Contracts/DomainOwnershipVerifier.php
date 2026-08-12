<?php

namespace App\Domain\Identity\Contracts;

interface DomainOwnershipVerifier
{
    /** @return array{verified:bool,evidence_checksum:string} */
    public function verifyTxtRecord(string $hostname, string $verificationToken): array;
}
