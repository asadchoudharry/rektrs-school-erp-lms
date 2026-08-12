<?php

namespace App\Console\Commands;

use App\Domain\Authentication\Actions\BootstrapPlatformOwner as BootstrapPlatformOwnerAction;
use App\Domain\Authentication\Support\TotpVerifier;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use JsonException;

final class BootstrapPlatformOwner extends Command
{
    protected $signature = 'platform:bootstrap-owner
        {--name= : The first platform operator name}
        {--email= : The first platform operator email}
        {--credentials-stdin : Read a JSON object containing password, totp_secret, and totp_code from standard input}';

    protected $description = 'Create the first MFA-protected platform owner exactly once';

    public function handle(BootstrapPlatformOwnerAction $bootstrap, TotpVerifier $totp): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Operator name')));
        $email = trim((string) ($this->option('email') ?: $this->ask('Operator email')));

        try {
            if ($this->option('credentials-stdin')) {
                $credentials = json_decode(
                    stream_get_contents(STDIN) ?: '',
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );
                if (! is_array($credentials)) {
                    throw new JsonException('Credentials input must be a JSON object.');
                }

                $password = (string) ($credentials['password'] ?? '');
                $totpSecret = (string) ($credentials['totp_secret'] ?? '');
                $totpCode = (string) ($credentials['totp_code'] ?? '');
            } else {
                $password = (string) $this->secret('Password (14+ characters, mixed case, number and symbol)');
                $confirmation = (string) $this->secret('Confirm password');
                if (! hash_equals($password, $confirmation)) {
                    $this->components->error('Password confirmation did not match.');

                    return self::FAILURE;
                }

                $totpSecret = $totp->generateSecret();
                $this->newLine();
                $this->components->info('Add this one-time authenticator URI to your TOTP application:');
                $this->line($totp->provisioningUri($totpSecret, $email, (string) config('app.name')));
                $this->newLine();
                $totpCode = (string) $this->ask('Enter the current six-digit authenticator code');
            }

            $result = $bootstrap->handle($name, $email, $password, $totpSecret, $totpCode);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        } catch (JsonException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('The first platform owner was created with verified TOTP MFA.');
        $this->line('For the first login, use the next authenticator code after the current code rotates.');
        $this->warn('Store these recovery codes securely. They will not be shown again:');
        foreach ($result['recovery_codes'] as $recoveryCode) {
            $this->line($recoveryCode);
        }

        return self::SUCCESS;
    }
}
