<?php

namespace App\Domain\Release\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Release\Models\ReleaseMigrationRehearsal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordReleaseMigrationRehearsal
{
    /** @param array<string, mixed> $input
     * @return array{rehearsal:ReleaseMigrationRehearsal,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('release.migrations.record');
        $context = app(TenantContext::class);
        $preparedByHash = hash('sha256', $context->tenantId().':'.$actor->getKey());

        return DB::transaction(function () use ($input, $preparedByHash): array {
            $existing = ReleaseMigrationRehearsal::query()
                ->where('rehearsal_key', $input['rehearsal_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->report_checksum, $input['report_checksum'])) {
                    throw ValidationException::withMessages([
                        'rehearsal_key' => 'Migration rehearsal was replayed with different evidence.',
                    ]);
                }

                return ['rehearsal' => $existing, 'replayed' => true];
            }

            $reconciled = (int) $input['source_row_count'] === (int) $input['target_row_count']
                && (int) $input['control_count'] === (int) $input['passed_control_count']
                && (int) $input['blocking_item_count'] === 0;

            return [
                'rehearsal' => ReleaseMigrationRehearsal::query()->create([
                    ...$input,
                    'prepared_by_hash' => $preparedByHash,
                    'status' => $reconciled ? 'reconciled' : 'blocked',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
