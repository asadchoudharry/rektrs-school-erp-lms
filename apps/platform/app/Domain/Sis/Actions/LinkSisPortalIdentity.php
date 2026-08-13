<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\SisPortalIdentity;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class LinkSisPortalIdentity
{
    /**
     * @param array<string, mixed> $input
     * @return array{identity: SisPortalIdentity, replayed: bool}
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('sis.portals.manage');
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.']);
        }

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $keyHash = hash('sha256', implode('|', ['sis.portal.identity', $tenantId, $institutionId, $idempotencyKey]));
        $fingerprint = hash('sha256', json_encode([
            'tenant_id' => $tenantId,
            'institution_id' => $institutionId,
            'user_id' => $input['user_id'],
            'role_type' => $input['role_type'],
            'student_id' => $input['student_id'] ?? null,
            'guardian_id' => $input['guardian_id'] ?? null,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $fingerprint, $input, $institutionId, $keyHash, $tenantId): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sis-portal-identity:{$keyHash}"]);
            $existing = SisPortalIdentity::query()->where('request_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Portal identity replay does not match the original request.']);
                }

                return ['identity' => $existing, 'replayed' => true];
            }

            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sis-portal-user:{$tenantId}:{$institutionId}:{$input['user_id']}"]);
            $principalId = $input['role_type'] === 'student' ? $input['student_id'] : $input['guardian_id'];
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sis-portal-principal:{$tenantId}:{$institutionId}:{$input['role_type']}:{$principalId}"]);
            $user = User::query()->where('status', 'active')->findOrFail($input['user_id']);
            TenantMembership::query()
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->firstOrFail();
            if ($input['role_type'] === 'student') {
                Student::query()->where('institution_id', $institutionId)->findOrFail($principalId);
            } else {
                Guardian::query()
                    ->whereHas('students', fn ($query) => $query->where('institution_id', $institutionId))
                    ->findOrFail($principalId);
            }

            $alreadyLinked = SisPortalIdentity::query()
                ->where('institution_id', $institutionId)
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($alreadyLinked !== null) {
                throw ValidationException::withMessages(['user_id' => 'This account already has an active SIS portal identity.']);
            }
            $principalColumn = $input['role_type'] === 'student' ? 'student_id' : 'guardian_id';
            if (SisPortalIdentity::query()
                ->where('institution_id', $institutionId)
                ->where('role_type', $input['role_type'])
                ->where($principalColumn, $principalId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([$principalColumn => 'This SIS principal already has an active portal identity.']);
            }

            $identity = SisPortalIdentity::query()->create([
                'institution_id' => $institutionId,
                'user_id' => $user->getKey(),
                'role_type' => $input['role_type'],
                'student_id' => $input['student_id'] ?? null,
                'guardian_id' => $input['guardian_id'] ?? null,
                'status' => 'active',
                'request_key_hash' => $keyHash,
                'request_fingerprint' => $fingerprint,
                'linked_by' => $actor->getKey(),
                'linked_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.portal.identity.linked',
                'aggregate_type' => 'sis_portal_identity',
                'aggregate_id' => $identity->getKey(),
                'after' => [
                    'user_id' => $identity->user_id,
                    'role_type' => $identity->role_type,
                    'student_id' => $identity->student_id,
                    'guardian_id' => $identity->guardian_id,
                ],
                'metadata' => ['request_key_hash' => $keyHash, 'request_fingerprint' => $fingerprint],
                'occurred_at' => now(),
            ]);

            return ['identity' => $identity, 'replayed' => false];
        }, attempts: 3);
    }
}
