<?php

namespace App\Domain\Onboarding\Support;

final class SelfServiceMailTransport
{
    public static function available(): bool
    {
        $mailer = config('mail.default');
        if (! is_string($mailer) || ! in_array($mailer, ['smtp', 'ses', 'mailgun', 'postmark', 'resend'], true)) {
            return false;
        }

        $configuration = config("mail.mailers.{$mailer}");
        if (! is_array($configuration) || ($configuration['transport'] ?? null) !== $mailer) {
            return false;
        }

        $from = config('mail.from.address');
        if (! is_string($from) || filter_var($from, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/@(example\.com|example\.test|localhost)$/i', $from) === 1) {
            return false;
        }

        return match ($mailer) {
            'smtp' => self::validSmtp($configuration),
            'ses' => self::filled(config('services.ses.key'))
                && self::filled(config('services.ses.secret'))
                && self::filled(config('services.ses.region')),
            'mailgun' => self::filled(config('services.mailgun.domain'))
                && self::filled(config('services.mailgun.secret')),
            'postmark' => self::filled(config('services.postmark.token')),
            'resend' => self::filled(config('services.resend.key')),
            default => false,
        };
    }

    /** @param array<string, mixed> $configuration */
    private static function validSmtp(array $configuration): bool
    {
        $host = $configuration['host'] ?? null;
        $port = $configuration['port'] ?? null;
        $username = $configuration['username'] ?? null;
        $password = $configuration['password'] ?? null;

        return self::filled($host)
            && ! in_array(strtolower((string) $host), ['localhost', '127.0.0.1', '::1', 'mailpit', 'mailhog'], true)
            && is_numeric($port)
            && (int) $port > 0
            && (int) $port <= 65535
            && ! (self::filled($username) xor self::filled($password));
    }

    private static function filled(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
