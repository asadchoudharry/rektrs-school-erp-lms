<?php

namespace App\Domain\Onboarding\Support;

final class SelfServiceMailTransport
{
    public static function available(): bool
    {
        if (config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp') {
            return false;
        }

        $host = config('mail.mailers.smtp.host');
        $port = config('mail.mailers.smtp.port');
        $from = config('mail.from.address');
        $username = config('mail.mailers.smtp.username');
        $password = config('mail.mailers.smtp.password');

        return is_string($host)
            && trim($host) !== ''
            && ! in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', 'mailpit', 'mailhog'], true)
            && is_numeric($port)
            && (int) $port > 0
            && (int) $port <= 65535
            && is_string($from)
            && filter_var($from, FILTER_VALIDATE_EMAIL) !== false
            && ! (is_string($username) xor is_string($password));
    }
}
