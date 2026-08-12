<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Domain\PlatformSecurity\Support\SecurityPolicyCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransitionSecurityFinding
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{finding:object,replayed:bool} */
    public function handle(User $actor, string $findingId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.findings.manage');
        $tenantId = $this->tenantContext->tenantId();
        $eventKeyHash = SecurityEvidence::referenceHash($input['event_key']);

        return DB::transaction(function () use ($actor, $tenantId, $findingId, $input, $eventKeyHash): array {
            $existingEvent = DB::table('security_finding_events')
                ->where('tenant_id', $tenantId)
                ->where('event_key_hash', $eventKeyHash)
                ->first();
            if ($existingEvent) {
                return [
                    'finding' => DB::table('security_findings')->where('id', $findingId)->first(),
                    'replayed' => true,
                ];
            }

            $finding = DB::table('security_findings')
                ->where('tenant_id', $tenantId)
                ->where('id', $findingId)
                ->lockForUpdate()
                ->first();
            abort_unless($finding, 404);
            SecurityPolicyCatalog::assertFindingTransition($finding->status, $input['transition']);
            if ($input['transition'] === 'resolved' && empty($input['resolution_checksum'])) {
                throw ValidationException::withMessages([
                    'resolution_checksum' => 'Resolved findings require immutable resolution evidence.',
                ]);
            }

            $actorHash = SecurityEvidence::actorHash($actor);
            if (in_array($finding->severity, ['critical', 'high'], true)
                && $input['transition'] === 'resolved'
                && $finding->owner_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'resolution' => 'High-impact finding ownership and resolution verification require different actors.',
                ]);
            }

            DB::table('security_findings')->where('id', $findingId)->update([
                'status' => $input['transition'],
                'resolution_checksum' => $input['transition'] === 'resolved' ? $input['resolution_checksum'] : null,
                'resolved_at' => $input['transition'] === 'resolved' ? $input['occurred_at'] : null,
                'updated_at' => now(),
            ]);
            DB::table('security_finding_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'finding_id' => $findingId,
                'event_key_hash' => $eventKeyHash,
                'from_status' => $finding->status,
                'to_status' => $input['transition'],
                'actor_hash' => $actorHash,
                'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['occurred_at'],
                'created_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.finding.transitioned',
                'security_finding',
                $findingId,
                ['status' => $input['transition'], 'evidence_checksum' => $input['evidence_checksum']],
                ['status' => $finding->status],
            );

            return [
                'finding' => DB::table('security_findings')->where('id', $findingId)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
