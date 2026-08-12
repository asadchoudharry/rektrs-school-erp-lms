<?php

namespace App\Domain\Mobile\Actions;

use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Domain\Mobile\Models\MobileSyncCheckpoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordMobileSyncCheckpoint
{
    private const ALLOWED_COLLECTIONS = [
        'profile',
        'children',
        'attendance',
        'timetable',
        'learning',
        'results',
        'fees',
        'communications',
        'teacher_classes',
    ];

    /** @param array<string, mixed> $input
     * @return array{checkpoint:MobileSyncCheckpoint,replayed:bool}
     */
    public function handle(User $actor, MobileDeviceInstallation $installation, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.sync.pull');
        $this->assertActiveInstallation($actor, $installation);

        return DB::transaction(function () use ($input, $installation): array {
            if (array_diff($input['collections'], self::ALLOWED_COLLECTIONS) !== []) {
                throw ValidationException::withMessages(['collections' => 'Mobile sync requested an unsupported collection.']);
            }

            if ((int) $input['to_server_sequence'] < (int) $input['from_server_sequence']) {
                throw ValidationException::withMessages(['to_server_sequence' => 'Mobile sync sequence cannot move backwards.']);
            }

            $existing = MobileSyncCheckpoint::query()
                ->where('checkpoint_key', $input['checkpoint_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    (int) $existing->from_server_sequence !== (int) $input['from_server_sequence']
                    || (int) $existing->to_server_sequence !== (int) $input['to_server_sequence']
                    || $existing->response_checksum !== $input['response_checksum']
                ) {
                    throw ValidationException::withMessages([
                        'checkpoint_key' => 'Mobile checkpoint identity was replayed with different sync evidence.',
                    ]);
                }

                return ['checkpoint' => $existing, 'replayed' => true];
            }

            $latestSequence = (int) (MobileSyncCheckpoint::query()
                ->where('mobile_device_installation_id', $installation->getKey())
                ->max('to_server_sequence') ?? 0);
            if ((int) $input['from_server_sequence'] < $latestSequence) {
                throw ValidationException::withMessages(['from_server_sequence' => 'A stale mobile cursor cannot replace a newer checkpoint.']);
            }

            return [
                'checkpoint' => MobileSyncCheckpoint::query()->create([
                    'mobile_device_installation_id' => $installation->getKey(),
                    ...$input,
                    'pulled_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function assertActiveInstallation(User $actor, MobileDeviceInstallation $installation): void
    {
        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }
    }
}
