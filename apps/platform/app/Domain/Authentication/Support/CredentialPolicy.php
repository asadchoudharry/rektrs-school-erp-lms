<?php

namespace App\Domain\Authentication\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CredentialPolicy
{
    public function validate(string $password, string $name, string $email): void
    {
        $violations = [];

        if (strlen($password) < 14) {
            $violations[] = 'Password must contain at least 14 characters.';
        }
        if (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password)) {
            $violations[] = 'Password must contain upper- and lower-case letters.';
        }
        if (! preg_match('/\d/', $password) || ! preg_match('/[^a-zA-Z0-9]/', $password)) {
            $violations[] = 'Password must contain a number and a symbol.';
        }

        $lowerPassword = Str::lower($password);
        $emailLocalPart = Str::before(Str::lower($email), '@');
        $nameTokens = preg_split('/[^a-z0-9]+/', Str::lower($name)) ?: [];
        $identityTokens = array_filter(
            [$emailLocalPart, ...$nameTokens],
            static fn (string $token): bool => strlen($token) >= 4,
        );

        foreach ($identityTokens as $identityToken) {
            if (str_contains($lowerPassword, $identityToken)) {
                $violations[] = 'Password must not contain the operator name or email identifier.';
                break;
            }
        }

        if ($violations !== []) {
            throw ValidationException::withMessages(['password' => $violations]);
        }
    }
}
