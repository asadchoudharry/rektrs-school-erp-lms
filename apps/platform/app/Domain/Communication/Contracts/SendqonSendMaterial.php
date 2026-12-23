<?php

namespace App\Domain\Communication\Contracts;

interface SendqonSendMaterial
{
    /**
     * Resolve only from the specified tenant's governed secret reference and
     * approved recipient/template records. Never accept arbitrary request input.
     *
     * @return array{token: string, to: string, body: string}|null
     */
    public function resolve(string $tenantId, string $deliveryId, string $secretReferenceId, string $credentialProfileId): ?array;
}
