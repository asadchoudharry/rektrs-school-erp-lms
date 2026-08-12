<?php

namespace App\Domain\Mobile\Actions;

use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Domain\Mobile\Models\MobileSyncCommand;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueueMobileCommandBatch
{
    private const ALLOWED_COMMANDS = [
        'attendance.register.submit',
        'learning.submission.create',
        'learning.submission.grade',
        'communication.acknowledge',
        'payment.intent.create',
    ];

    /** @param array<string, mixed> $input
     * @return array{commands:list<MobileSyncCommand>,replayed:int}
     */
    public function handle(User $actor, MobileDeviceInstallation $installation, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.sync.commands');
        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }

        return DB::transaction(function () use ($input, $installation): array {
            $records = [];
            $replayed = 0;

            foreach ($input['commands'] as $command) {
                if (! in_array($command['command_type'], self::ALLOWED_COMMANDS, true)) {
                    throw ValidationException::withMessages(['commands' => 'Mobile command type is not allowlisted.']);
                }

                $existing = MobileSyncCommand::query()
                    ->where('idempotency_key', $command['idempotency_key'])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if (
                        $existing->command_key !== $command['command_key']
                        || $existing->payload_checksum !== $command['payload_checksum']
                        || $existing->aggregate_reference_hash !== $command['aggregate_reference_hash']
                    ) {
                        throw ValidationException::withMessages([
                            'commands' => 'Mobile command idempotency key was replayed with different evidence.',
                        ]);
                    }
                    $records[] = $existing;
                    $replayed++;

                    continue;
                }

                $records[] = MobileSyncCommand::query()->create([
                    'mobile_device_installation_id' => $installation->getKey(),
                    ...$command,
                    'status' => 'queued',
                ]);
            }

            return ['commands' => $records, 'replayed' => $replayed];
        }, attempts: 3);
    }
}
