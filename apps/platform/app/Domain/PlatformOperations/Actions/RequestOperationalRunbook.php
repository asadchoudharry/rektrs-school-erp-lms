<?php

namespace App\Domain\PlatformOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformOperations\Support\OperationsEvidence;
use App\Domain\PlatformOperations\Support\OperationsPolicyCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestOperationalRunbook
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{request:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.operations.actions.request');
        OperationsPolicyCatalog::assertAction($input['action_type']);
        $tenantId = $this->tenantContext->tenantId();
        $requestKeyHash = OperationsEvidence::referenceHash($input['request_key']);
        $resourceHash = OperationsEvidence::referenceHash($input['resource_reference']);
        $requestChecksum = OperationsEvidence::checksum([
            'action_type' => $input['action_type'],
            'resource_reference_hash' => $resourceHash,
            'reason_code' => $input['reason_code'],
            'dry_run_checksum' => $input['dry_run_checksum'],
            'rollback_plan_checksum' => $input['rollback_plan_checksum'],
            'expires_at' => $input['expires_at'],
        ]);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $requestKeyHash,
            $resourceHash,
            $requestChecksum,
        ): array {
            $existing = DB::table('operations_action_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->request_checksum !== $requestChecksum) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Runbook key was replayed with different operational evidence.',
                    ]);
                }

                return ['request' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            $actorHash = OperationsEvidence::actorHash($actor);
            DB::table('operations_action_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'request_key_hash' => $requestKeyHash,
                'action_type' => $input['action_type'],
                'resource_reference_hash' => $resourceHash,
                'reason_code' => $input['reason_code'],
                'status' => 'pending_approval',
                'requested_by_hash' => $actorHash,
                'request_checksum' => $requestChecksum,
                'dry_run_checksum' => $input['dry_run_checksum'],
                'rollback_plan_checksum' => $input['rollback_plan_checksum'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.operations.runbook.requested',
                'aggregate_type' => 'operations_action_request',
                'aggregate_id' => $id,
                'after' => [
                    'action_type' => $input['action_type'],
                    'request_checksum' => $requestChecksum,
                    'status' => 'pending_approval',
                ],
                'occurred_at' => now(),
            ]);

            return [
                'request' => DB::table('operations_action_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
