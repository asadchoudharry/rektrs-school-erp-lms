<?php

namespace App\Domain\Communication\Providers;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

final class SendqonSmsTransport
{
    public function submit(#[SensitiveParameter] string $token, string $to, string $body, string $key): string
    {
        $response = Http::acceptJson()
            ->withToken($token)
            ->withHeaders(['Idempotency-Key' => $key])
            ->withoutRedirecting()
            ->connectTimeout(5)
            ->timeout(15)
            ->post(SendqonSmsProfile::ORIGIN.'/api/v1/messages/sms', [
                'to' => $to,
                'body' => $body,
            ]);

        $id = $response->json('data.id');
        if ($response->status() !== 202 || (! is_int($id) && ! is_string($id)) || trim((string) $id) === '') {
            throw new RuntimeException('Sendqon acceptance not confirmed.');
        }

        return hash('sha256', (string) $id);
    }
}
