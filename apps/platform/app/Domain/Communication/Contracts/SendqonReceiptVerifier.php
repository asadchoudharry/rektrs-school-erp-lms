<?php

namespace App\Domain\Communication\Contracts;

interface SendqonReceiptVerifier
{
    /** @param array<string, mixed> $payload */
    public function verify(string $provider, array $payload, string $signature): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *   event_id:string,
     *   event_type:string,
     *   status:string,
     *   message_id:string,
     *   failure_code?:string|null,
     *   occurred_at?:string|null
     * }
     */
    public function normalize(string $provider, array $payload): array;
}
