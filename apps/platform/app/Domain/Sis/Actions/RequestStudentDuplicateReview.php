<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentDuplicateCase;
use App\Domain\Sis\Models\StudentIdentityAlias;
use App\Domain\Sis\Support\StudentGovernanceFingerprint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestStudentDuplicateReview
{
    private const SIGNALS = ['same_name', 'same_date_of_birth', 'same_guardian_contact', 'same_legacy_identity', 'manual_document_match'];

    /**
     * @param  array<string, mixed>  $input
     * @return array{case:StudentDuplicateCase,replayed:bool}
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('sis.duplicates.reconcile');
        $this->assertInput($input, $idempotencyKey);
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();
        $requestKeyHash = hash('sha256', $idempotencyKey);
        $fingerprint = StudentGovernanceFingerprint::make('duplicate-review', $tenantId, $input);

        return DB::transaction(function () use ($actor, $fingerprint, $input, $institutionId, $requestKeyHash, $tenantId): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sis-duplicate-review-request:{$tenantId}:{$requestKeyHash}"]);
            $existing = StudentDuplicateCase::query()->where('request_key_hash', $requestKeyHash)->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key belongs to a different duplicate-review request.']);
                }

                return ['case' => $existing, 'replayed' => true];
            }

            $studentIds = [$input['canonical_student_id'], $input['duplicate_student_id']];
            sort($studentIds, SORT_STRING);
            foreach ($studentIds as $studentId) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sis-student-governance:{$tenantId}:{$studentId}"]);
            }
            $students = Student::query()
                ->where('institution_id', $institutionId)
                ->whereIn('id', $studentIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $canonical = $students->get($input['canonical_student_id']);
            $duplicate = $students->get($input['duplicate_student_id']);
            if ($canonical === null || $duplicate === null || $canonical->getKey() === $duplicate->getKey()) {
                throw ValidationException::withMessages(['students' => 'Two different students from the active institution are required.']);
            }
            if ((int) $canonical->profile_version !== (int) $input['expected_canonical_version']
                || (int) $duplicate->profile_version !== (int) $input['expected_duplicate_version']) {
                throw ValidationException::withMessages(['students' => 'A student profile changed after this review screen was loaded.']);
            }
            if ($canonical->status === 'inactive' || $duplicate->status === 'inactive') {
                throw ValidationException::withMessages(['students' => 'An inactive or already canonicalized record cannot open another duplicate case.']);
            }
            $alreadyAliased = StudentIdentityAlias::query()
                ->whereIn('alias_student_id', $studentIds)
                ->lockForUpdate()
                ->exists();
            if ($alreadyAliased) {
                throw ValidationException::withMessages(['students' => 'One selected record is already an identity alias.']);
            }
            $pending = StudentDuplicateCase::query()
                ->where('status', 'pending')
                ->where(function ($query) use ($studentIds): void {
                    $query->whereIn('canonical_student_id', $studentIds)->orWhereIn('duplicate_student_id', $studentIds);
                })
                ->lockForUpdate()
                ->exists();
            if ($pending) {
                throw ValidationException::withMessages(['students' => 'One selected student already has a pending duplicate review.']);
            }

            $signals = array_values(array_unique($input['matching_signals']));
            sort($signals, SORT_STRING);
            $case = StudentDuplicateCase::query()->create([
                'institution_id' => $institutionId,
                'canonical_student_id' => $canonical->getKey(),
                'duplicate_student_id' => $duplicate->getKey(),
                'expected_canonical_version' => $input['expected_canonical_version'],
                'expected_duplicate_version' => $input['expected_duplicate_version'],
                'matching_signals' => $signals,
                'confidence_basis_points' => $input['confidence_basis_points'],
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
                'action' => 'sis.student.duplicate_review.requested',
                'aggregate_type' => 'sis_duplicate_student_case',
                'aggregate_id' => $case->getKey(),
                'before' => ['canonical_version' => $canonical->profile_version, 'duplicate_version' => $duplicate->profile_version],
                'after' => ['status' => 'pending', 'confidence_basis_points' => $case->confidence_basis_points],
                'metadata' => ['matching_signals' => $signals, 'maker_checker_required' => true],
                'occurred_at' => now(),
            ]);

            return ['case' => $case, 'replayed' => false];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input */
    private function assertInput(array $input, string $idempotencyKey): void
    {
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.']);
        }
        $allowed = [
            'canonical_student_id', 'duplicate_student_id', 'expected_canonical_version',
            'expected_duplicate_version', 'matching_signals', 'confidence_basis_points', 'reason', 'evidence_checksum',
        ];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['request' => 'Unknown or server-owned duplicate-review input is not allowed.']);
        }
        foreach (['canonical_student_id', 'duplicate_student_id'] as $field) {
            if (! isset($input[$field]) || ! is_string($input[$field]) || preg_match('/^[0-9a-f-]{36}$/i', $input[$field]) !== 1) {
                throw ValidationException::withMessages([$field => 'A valid student identifier is required.']);
            }
        }
        foreach (['expected_canonical_version', 'expected_duplicate_version'] as $field) {
            if (! isset($input[$field]) || ! is_int($input[$field]) || $input[$field] < 1) {
                throw ValidationException::withMessages([$field => 'A current positive version is required.']);
            }
        }
        if (! isset($input['matching_signals']) || ! is_array($input['matching_signals']) || count($input['matching_signals']) < 2
            || array_diff($input['matching_signals'], self::SIGNALS) !== []) {
            throw ValidationException::withMessages(['matching_signals' => 'At least two supported matching signals are required.']);
        }
        if (! isset($input['confidence_basis_points']) || ! is_int($input['confidence_basis_points'])
            || $input['confidence_basis_points'] < 5000 || $input['confidence_basis_points'] > 10000) {
            throw ValidationException::withMessages(['confidence_basis_points' => 'Confidence must be between 5000 and 10000 basis points.']);
        }
        if (mb_strlen(trim((string) ($input['reason'] ?? ''))) < 10 || mb_strlen(trim((string) $input['reason'])) > 500) {
            throw ValidationException::withMessages(['reason' => 'A review reason between 10 and 500 characters is required.']);
        }
        if (preg_match('/^[a-f0-9]{64}$/', (string) ($input['evidence_checksum'] ?? '')) !== 1) {
            throw ValidationException::withMessages(['evidence_checksum' => 'A valid evidence checksum is required.']);
        }
    }
}
