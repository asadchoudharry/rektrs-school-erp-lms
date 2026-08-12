<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileBackgroundJob;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueueMobileBackgroundJob
{
    private const ALLOWED_TASKS = ['mobile.sync', 'media.finalize', 'push.receipts.pull'];

    /** @param array<string, mixed> $input
     * @return array{job:MobileBackgroundJob,replayed:bool}
     */
    public function handle(User $actor, MobileDeviceInstallation $installation, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.background-jobs.create');
        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }
        if (! in_array($input['task_type'], self::ALLOWED_TASKS, true)) {
            throw ValidationException::withMessages(['task_type' => 'Mobile background task is not allowlisted.']);
        }

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($input, $installation, $context, $institutionId): array {
            $existing = MobileBackgroundJob::query()
                ->where('idempotency_key', $input['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->task_type !== $input['task_type']
                    || $existing->payload_checksum !== $input['payload_checksum']
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Mobile background job was replayed with different evidence.',
                    ]);
                }

                return ['job' => $existing, 'replayed' => true];
            }

            return [
                'job' => MobileBackgroundJob::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'mobile_device_installation_id' => $installation->getKey(),
                    ...$input,
                    'attempt_count' => 0,
                    'status' => 'queued',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
