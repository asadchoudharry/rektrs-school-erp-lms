<?php

namespace App\Domain\Learning\Contracts;

use App\Domain\Learning\Models\LearningCertificateIssuance;

interface LearningCertificateRenderer
{
    /** @return array{disk: string, path: string, checksum: string, mime: string, size_bytes: int} */
    public function render(LearningCertificateIssuance $issuance): array;
}
