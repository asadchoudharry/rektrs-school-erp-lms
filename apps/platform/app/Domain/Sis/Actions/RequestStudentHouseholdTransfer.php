<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentHouseholdTransferRequest;
use App\Domain\Sis\Support\StudentGovernanceFingerprint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestStudentHouseholdTransfer
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{request:StudentHouseholdTransferRequest,replayed:bool}
     */
    public function handle(User $actor, string $studentId, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('sis.households.transfer.request');
        $this->assertInput($input, $idempotencyKey);

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();
        $requestKeyHash = hash('sha256', $idempotencyKey);
        $fingerprint = StudentGovernanceFingerprint::make('household-transfer', $tenantId, [
            'student_id' => $studentId,
            ...$input,
        ]);

        return DB::transaction(function () use ($actor, $fingerprint, $input, $institutionId, $requestKeyHash, $studentId, $tenantId): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                "sis-household-transfer-request:{$tenantId}:{$requestKeyHash}",
            ]);
            $existing = StudentHouseholdTransferRequest::query()
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if ($existing->student_id !== $studentId || ! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key belongs to a different household-transfer request.']);
                }

                return ['request' => $existing, 'replayed' => true];
            }

            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sis-student-governance:{$tenantId}:{$studentId}"]);
            $student = Student::query()
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->findOrFail($studentId);
            if ($student->household_id === null) {
                throw ValidationException::withMessages(['student' => 'The student has no source household to transfer.']);
            }
            if ($student->status === 'inactive') {
                throw ValidationException::withMessages(['student' => 'An inactive or canonicalized student cannot be transferred.']);
            }
            if ((int) $student->profile_version !== (int) $input['expected_student_version']) {
                throw ValidationException::withMessages(['expected_student_version' => 'The student changed after this screen was loaded.']);
            }
            if ($student->household_id !== $input['source_household_id']) {
                throw ValidationException::withMessages(['source_household_id' => 'The source household is stale.']);
            }
            if ($input['source_household_id'] === $input['target_household_id']) {
                throw ValidationException::withMessages(['target_household_id' => 'The target household must be different from the source household.']);
            }

            $householdIds = [$input['source_household_id'], $input['target_household_id']];
            sort($householdIds, SORT_STRING);
            $households = Household::query()
                ->where('institution_id', $institutionId)
                ->whereIn('id', $householdIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $source = $households->get($input['source_household_id']);
            $target = $households->get($input['target_household_id']);
            if ($source === null || $target === null || $target->status !== 'active') {
                throw ValidationException::withMessages(['target_household_id' => 'Both households must exist and the target must be active in this tenant.']);
            }
            if ((int) $source->profile_version !== (int) $input['expected_source_household_version']) {
                throw ValidationException::withMessages(['expected_source_household_version' => 'The source household changed after this screen was loaded.']);
            }
            if ((int) $target->profile_version !== (int) $input['expected_target_household_version']) {
                throw ValidationException::withMessages(['expected_target_household_version' => 'The target household changed after this screen was loaded.']);
            }

            $guardian = Guardian::query()
                ->whereKey($input['target_primary_guardian_id'])
                ->where('household_id', $target->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($guardian === null) {
                throw ValidationException::withMessages(['target_primary_guardian_id' => 'The selected primary guardian does not belong to the active target household.']);
            }
            $pending = StudentHouseholdTransferRequest::query()
                ->where('student_id', $student->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();
            if ($pending) {
                throw ValidationException::withMessages(['student' => 'This student already has a pending household transfer.']);
            }

            $request = StudentHouseholdTransferRequest::query()->create([
                'institution_id' => $institutionId,
                'student_id' => $student->getKey(),
                'source_household_id' => $source->getKey(),
                'target_household_id' => $target->getKey(),
                'target_primary_guardian_id' => $guardian->getKey(),
                'expected_student_version' => $input['expected_student_version'],
                'expected_source_household_version' => $input['expected_source_household_version'],
                'expected_target_household_version' => $input['expected_target_household_version'],
                'target_relationship' => trim($input['target_relationship']),
                'target_financial_responsibility' => (bool) $input['target_financial_responsibility'],
                'target_can_pick_up' => (bool) $input['target_can_pick_up'],
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $fingerprint,
                'reason_ciphertext' => trim($input['reason']),
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'pending',
                'requested_by' => $actor->getKey(),
                'requested_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.student.household_transfer.requested',
                'aggregate_type' => 'sis_household_transfer_request',
                'aggregate_id' => $request->getKey(),
                'before' => ['household_id' => $source->getKey(), 'student_version' => $student->profile_version],
                'after' => ['household_id' => $target->getKey(), 'status' => 'pending'],
                'metadata' => ['student_id' => $student->getKey(), 'maker_checker_required' => true],
                'occurred_at' => now(),
            ]);

            return ['request' => $request, 'replayed' => false];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input */
    private function assertInput(array $input, string $idempotencyKey): void
    {
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.']);
        }
        $allowed = [
            'source_household_id', 'target_household_id', 'target_primary_guardian_id',
            'expected_student_version', 'expected_source_household_version', 'expected_target_household_version',
            'target_relationship', 'target_financial_responsibility', 'target_can_pick_up', 'reason', 'evidence_checksum',
        ];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['request' => 'Unknown or server-owned household-transfer input is not allowed.']);
        }
        foreach (['expected_student_version', 'expected_source_household_version', 'expected_target_household_version'] as $field) {
            if (! isset($input[$field]) || ! is_int($input[$field]) || $input[$field] < 1) {
                throw ValidationException::withMessages([$field => 'A current positive version is required.']);
            }
        }
        foreach (['source_household_id', 'target_household_id', 'target_primary_guardian_id'] as $field) {
            if (! isset($input[$field]) || ! is_string($input[$field]) || ! preg_match('/^[0-9a-f-]{36}$/i', $input[$field])) {
                throw ValidationException::withMessages([$field => 'A valid scoped identifier is required.']);
            }
        }
        if (! isset($input['target_relationship']) || mb_strlen(trim((string) $input['target_relationship'])) < 2 || mb_strlen(trim((string) $input['target_relationship'])) > 60) {
            throw ValidationException::withMessages(['target_relationship' => 'A relationship between 2 and 60 characters is required.']);
        }
        foreach (['target_financial_responsibility', 'target_can_pick_up'] as $field) {
            if (! array_key_exists($field, $input) || ! is_bool($input[$field])) {
                throw ValidationException::withMessages([$field => 'An explicit authority decision is required.']);
            }
        }
        if (mb_strlen(trim((string) ($input['reason'] ?? ''))) < 10 || mb_strlen(trim((string) $input['reason'])) > 500) {
            throw ValidationException::withMessages(['reason' => 'A reason between 10 and 500 characters is required.']);
        }
        if (preg_match('/^[a-f0-9]{64}$/', (string) ($input['evidence_checksum'] ?? '')) !== 1) {
            throw ValidationException::withMessages(['evidence_checksum' => 'A valid evidence checksum is required.']);
        }
    }
}
