<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OpenSecurityFinding
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{finding:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.findings.manage');
        $tenantId = $this->tenantContext->tenantId();
        $findingKeyHash = SecurityEvidence::referenceHash($input['finding_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $findingKeyHash): array {
            $existing = DB::table('security_findings')
                ->where('tenant_id', $tenantId)
                ->where('finding_key_hash', $findingKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'finding_key' => 'Finding key was replayed with different evidence.',
                    ]);
                }

                return ['finding' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            $actorHash = SecurityEvidence::actorHash($actor);
            DB::table('security_findings')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'finding_key_hash' => $findingKeyHash,
                'control_key' => $input['control_key'],
                'severity' => $input['severity'],
                'status' => 'open',
                'asset_reference_hash' => SecurityEvidence::referenceHash($input['asset_reference']),
                'evidence_checksum' => $input['evidence_checksum'],
                'owner_hash' => $input['owner_hash'],
                'due_at' => $input['due_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('security_finding_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'finding_id' => $id,
                'event_key_hash' => SecurityEvidence::referenceHash($input['finding_key'].':opened'),
                'from_status' => 'detected',
                'to_status' => 'open',
                'actor_hash' => $actorHash,
                'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['opened_at'],
                'created_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.finding.opened',
                'security_finding',
                $id,
                ['status' => 'open', 'severity' => $input['severity'], 'evidence_checksum' => $input['evidence_checksum']],
            );

            return [
                'finding' => DB::table('security_findings')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
