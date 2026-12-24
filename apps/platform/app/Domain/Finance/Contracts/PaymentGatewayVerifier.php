<?php

namespace App\Domain\Finance\Contracts;

interface PaymentGatewayVerifier
{
    /** @param array<string, mixed> $payload */
    public function verify(string $provider, array $payload, string $signature): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *   event_id:string,
     *   event_type:string,
     *   status:string,
     *   family_account_id?:string,
     *   provider_reference?:string,
     *   currency?:string,
     *   amount_minor?:int,
     *   allocations?:list<array{finance_document_id:string,amount_minor:int}>
     * }
     */
    public function normalize(string $provider, array $payload): array;
}
