<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Configuration\Support\TenantNumberAllocator;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentEnrollmentReceipt;
use App\Domain\Sis\Models\StudentLifecycleEvent;
use App\Domain\Sis\Support\StudentEnrollmentFingerprint;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EnrollStudent
{
    public function __construct(
        private readonly StudentEnrollmentFingerprint $fingerprint,
        private readonly TenantNumberAllocator $numberAllocator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{student:Student,replayed:bool}
     */
    public function handle(
        User $actor,
        array $input,
        string $idempotencyKey,
    ): array {
        Gate::forUser($actor)->authorize('sis.students.enroll');

        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.',
            ]);
        }
        $this->rejectServerOwnedInput($input);
        $this->validateInput($input);

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);
        $academicSessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic session context is required.']);
        $scope = "sis.student.enroll.{$tenantId}";
        $legacyKeyHash = hash('sha256', $idempotencyKey);
        $requestKeyHash = hash('sha256', implode('|', [
            'sis.student.enroll',
            $tenantId,
            $idempotencyKey,
        ]));
        $requestFingerprint = $this->fingerprint->hash($input);

        return DB::transaction(function () use (
            $academicSessionId,
            $actor,
            $campusId,
            $input,
            $institutionId,
            $legacyKeyHash,
            $requestFingerprint,
            $requestKeyHash,
            $scope,
            $tenantId,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["sis-student-enrollment:{$requestKeyHash}"],
            );

            $receipt = StudentEnrollmentReceipt::query()
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($receipt !== null) {
                if (
                    ! hash_equals((string) $receipt->request_fingerprint, $requestFingerprint)
                    || $receipt->institution_id !== $institutionId
                    || $receipt->campus_id !== $campusId
                    || $receipt->academic_session_id !== $academicSessionId
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Student enrollment replay does not match the original payload or scope.',
                    ]);
                }

                return $this->receiptResult($receipt, true);
            }

            $legacyReceipt = DB::table('idempotency_keys')
                ->where('scope', $scope)
                ->where('key_hash', $legacyKeyHash)
                ->lockForUpdate()
                ->first();
            if ($legacyReceipt !== null) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'This legacy enrollment key has no verifiable request fingerprint and requires reconciliation.',
                ]);
            }

            $session = DB::table('academic_sessions')
                ->where('tenant_id', $tenantId)
                ->where('id', $academicSessionId)
                ->where('institution_id', $institutionId)
                ->where('campus_id', $campusId)
                ->whereIn('status', ['active', 'planning'])
                ->whereDate('starts_on', '<=', (string) $input['admitted_on'])
                ->whereDate('ends_on', '>=', (string) $input['admitted_on'])
                ->lockForUpdate()
                ->first();
            if ($session === null) {
                throw ValidationException::withMessages([
                    'admitted_on' => 'The admission date must fall inside the active campus session.',
                ]);
            }

            $section = DB::table('academic_sections')
                ->join('academic_classes', function ($join): void {
                    $join->on('academic_classes.id', '=', 'academic_sections.academic_class_id')
                        ->on('academic_classes.tenant_id', '=', 'academic_sections.tenant_id');
                })
                ->join('academic_programs', function ($join): void {
                    $join->on('academic_programs.id', '=', 'academic_classes.academic_program_id')
                        ->on('academic_programs.tenant_id', '=', 'academic_classes.tenant_id');
                })
                ->where('academic_sections.tenant_id', $tenantId)
                ->where('academic_sections.id', $input['academic_section_id'])
                ->where('academic_sections.campus_id', $campusId)
                ->where('academic_sections.status', 'active')
                ->where('academic_classes.status', 'active')
                ->where('academic_programs.status', 'active')
                ->where('academic_programs.institution_id', $institutionId)
                ->select('academic_sections.id')
                ->lockForUpdate()
                ->first();
            if ($section === null) {
                $this->rejectScopedReference();
            }
            $this->assertSequenceReferences($tenantId, $input);

            $guardianEmail = $this->normalizeEmail($input['guardian_email'] ?? null);
            $guardianPhone = $this->normalizePhone($input['guardian_phone'] ?? null);
            if ($guardianEmail === null && $guardianPhone === null) {
                throw ValidationException::withMessages([
                    'guardian' => 'A usable guardian email or phone is required.',
                ]);
            }
            $guardianEmailHash = $guardianEmail === null ? null : hash('sha256', $guardianEmail);
            $guardianPhoneHash = $guardianPhone === null ? null : hash('sha256', $guardianPhone);
            $guardianLockKeys = [];
            if ($guardianPhoneHash !== null) {
                $guardianLockKeys[] = "guardian-household:phone:{$tenantId}:{$guardianPhoneHash}";
            }
            if ($guardianEmailHash !== null) {
                $guardianLockKeys[] = "guardian-household:email:{$tenantId}:{$guardianEmailHash}";
            }
            sort($guardianLockKeys, SORT_STRING);
            foreach ($guardianLockKeys as $guardianLockKey) {
                DB::select(
                    'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                    [$guardianLockKey],
                );
            }

            $guardianMatches = Guardian::query()
                ->where('status', 'active')
                ->where(function ($query) use ($guardianEmailHash, $guardianPhoneHash): void {
                    if ($guardianPhoneHash !== null) {
                        $query->where('phone_hash', $guardianPhoneHash);
                    }
                    if ($guardianEmailHash !== null) {
                        if ($guardianPhoneHash === null) {
                            $query->where('email_hash', $guardianEmailHash);
                        } else {
                            $query->orWhere('email_hash', $guardianEmailHash);
                        }
                    }
                })
                ->lockForUpdate()
                ->get();

            $householdAllocationId = null;
            if ($guardianMatches->isEmpty()) {
                $householdId = (string) Str::uuid7();
                $householdNumber = $this->numberAllocator->allocate(
                    tenantId: $tenantId,
                    sequenceCode: 'HOUSEHOLD',
                    scopeType: 'tenant',
                    scopeId: $tenantId,
                    aggregateId: $householdId,
                    requestKeyHash: hash('sha256', "{$requestKeyHash}|household"),
                    sequenceId: (string) $input['household_number_sequence_id'],
                    periodKey: (string) $input['period_key'],
                    label: 'tenant household',
                    maxLength: 60,
                );
                $householdAllocationId = $householdNumber['id'];
                $household = Household::query()->create([
                    'id' => $householdId,
                    'household_number' => $householdNumber['rendered_number'],
                    'display_name' => trim((string) $input['household_name']),
                    'primary_language' => $input['primary_language'] ?? null,
                    'status' => 'active',
                ]);
                $guardian = Guardian::query()->create([
                    'household_id' => $household->getKey(),
                    'given_name' => trim((string) $input['guardian_given_name']),
                    'family_name' => $this->nullableTrim($input['guardian_family_name'] ?? null),
                    'email_ciphertext' => $guardianEmail,
                    'email_hash' => $guardianEmailHash,
                    'phone_ciphertext' => $guardianPhone,
                    'phone_hash' => $guardianPhoneHash,
                    'status' => 'active',
                ]);
            } else {
                $expectedGuardianName = $this->normalizedJoinedName([
                    $input['guardian_given_name'],
                    $input['guardian_family_name'] ?? null,
                ]);
                $exactMatches = $guardianMatches->filter(
                    fn (Guardian $candidate): bool => $this->normalizedJoinedName([
                        $candidate->given_name,
                        $candidate->family_name,
                    ]) === $expectedGuardianName,
                );
                $householdIds = $exactMatches->pluck('household_id')->unique()->values();
                if ($exactMatches->count() !== 1 || $householdIds->count() !== 1) {
                    throw ValidationException::withMessages([
                        'guardian' => 'Guardian contact evidence is ambiguous and requires reconciliation.',
                    ]);
                }
                /** @var Guardian $guardian */
                $guardian = $exactMatches->first();
                $household = Household::query()
                    ->whereKey($guardian->household_id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $normalizedStudentName = $this->normalizedJoinedName([
                $input['given_name'],
                $input['middle_name'] ?? null,
                $input['family_name'] ?? null,
            ]);
            $studentIdentityHash = hash('sha256', implode('|', [
                $tenantId,
                $institutionId,
                $normalizedStudentName,
                (string) $input['date_of_birth'],
            ]));
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["student-identity:{$studentIdentityHash}"],
            );
            $duplicateStudent = Student::query()
                ->where('institution_id', $institutionId)
                ->where(function ($query) use ($input, $normalizedStudentName, $studentIdentityHash): void {
                    $query->where('student_identity_hash', $studentIdentityHash)
                        ->orWhere(function ($legacyQuery) use ($input, $normalizedStudentName): void {
                            $legacyQuery
                                ->whereDate('date_of_birth', (string) $input['date_of_birth'])
                                ->whereRaw(
                                    "LOWER(TRIM(CONCAT_WS(' ', given_name, middle_name, family_name))) = ?",
                                    [$normalizedStudentName],
                                );
                        });
                })
                ->lockForUpdate()
                ->exists();
            if ($duplicateStudent) {
                throw ValidationException::withMessages([
                    'student' => 'A matching student already exists and requires duplicate reconciliation.',
                ]);
            }

            $rollNumber = $this->nullableTrim($input['roll_number'] ?? null);
            if ($rollNumber !== null) {
                $rollIdentity = hash('sha256', implode('|', [
                    $tenantId,
                    $academicSessionId,
                    (string) $section->id,
                    mb_strtolower($rollNumber),
                ]));
                DB::select(
                    'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                    ["enrollment-roll:{$rollIdentity}"],
                );
                if (Enrollment::query()
                    ->where('academic_session_id', $academicSessionId)
                    ->where('academic_section_id', $section->id)
                    ->where('roll_number', $rollNumber)
                    ->where('status', 'active')
                    ->whereNull('ended_on')
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'roll_number' => 'This roll number already belongs to an active enrollment.',
                    ]);
                }
            }

            $studentId = (string) Str::uuid7();
            $studentNumber = $this->numberAllocator->allocate(
                tenantId: $tenantId,
                sequenceCode: 'STUDENT',
                scopeType: 'tenant',
                scopeId: $tenantId,
                aggregateId: $studentId,
                requestKeyHash: hash('sha256', "{$requestKeyHash}|student"),
                sequenceId: (string) $input['student_number_sequence_id'],
                periodKey: (string) $input['period_key'],
                label: 'tenant student',
                maxLength: 80,
            );
            $studentEmail = $this->normalizeEmail($input['student_email'] ?? null);
            $studentPhone = $this->normalizePhone($input['student_phone'] ?? null);
            $student = Student::query()->create([
                'id' => $studentId,
                'institution_id' => $institutionId,
                'household_id' => $household->getKey(),
                'student_identity_hash' => $studentIdentityHash,
                'student_number' => $studentNumber['rendered_number'],
                'given_name' => trim((string) $input['given_name']),
                'middle_name' => $this->nullableTrim($input['middle_name'] ?? null),
                'family_name' => $this->nullableTrim($input['family_name'] ?? null),
                'date_of_birth' => $input['date_of_birth'],
                'gender' => $this->nullableTrim($input['gender'] ?? null),
                'email_ciphertext' => $studentEmail,
                'email_hash' => $studentEmail === null ? null : hash('sha256', $studentEmail),
                'phone_ciphertext' => $studentPhone,
                'phone_hash' => $studentPhone === null ? null : hash('sha256', $studentPhone),
                'admitted_on' => $input['admitted_on'],
                'status' => 'active',
            ]);

            DB::table('student_guardians')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'student_id' => $student->getKey(),
                'guardian_id' => $guardian->getKey(),
                'relationship' => $input['guardian_relationship'],
                'is_primary' => true,
                'has_financial_responsibility' => (bool) ($input['guardian_financial_responsibility'] ?? true),
                'can_pick_up' => (bool) ($input['guardian_can_pick_up'] ?? true),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $enrollment = Enrollment::query()->create([
                'campus_id' => $campusId,
                'academic_session_id' => $academicSessionId,
                'academic_section_id' => $section->id,
                'student_id' => $student->getKey(),
                'roll_number' => $rollNumber,
                'status' => 'active',
                'started_on' => $input['admitted_on'],
                'version' => 1,
            ]);

            StudentLifecycleEvent::query()->create([
                'student_id' => $student->getKey(),
                'enrollment_id' => $enrollment->getKey(),
                'actor_id' => $actor->getKey(),
                'event_type' => 'admitted',
                'metadata' => [
                    'academic_session_id' => $academicSessionId,
                    'academic_section_id' => $section->id,
                    'student_number_allocation_id' => $studentNumber['id'],
                ],
                'occurred_at' => now(),
            ]);

            $receipt = StudentEnrollmentReceipt::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'academic_session_id' => $academicSessionId,
                'household_id' => $household->getKey(),
                'guardian_id' => $guardian->getKey(),
                'student_id' => $student->getKey(),
                'enrollment_id' => $enrollment->getKey(),
                'student_number_allocation_id' => $studentNumber['id'],
                'household_number_allocation_id' => $householdAllocationId,
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $requestFingerprint,
                'enrolled_by' => $actor->getKey(),
                'enrolled_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.student.enrolled',
                'aggregate_type' => 'sis_student_enrollment_receipt',
                'aggregate_id' => $receipt->getKey(),
                'after' => [
                    'student_id' => $student->getKey(),
                    'enrollment_id' => $enrollment->getKey(),
                    'academic_session_id' => $academicSessionId,
                    'academic_section_id' => $section->id,
                ],
                'metadata' => [
                    'request_key_hash' => $requestKeyHash,
                    'request_fingerprint' => $requestFingerprint,
                    'student_number_allocation_id' => $studentNumber['id'],
                    'household_reused' => $householdAllocationId === null,
                ],
                'occurred_at' => now(),
            ]);

            DB::table('idempotency_keys')->insert([
                'id' => (string) Str::uuid7(),
                'scope' => $scope,
                'key_hash' => $legacyKeyHash,
                'resource_type' => 'sis_student_enrollment_receipt',
                'resource_id' => $receipt->getKey(),
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return ['student' => $student, 'replayed' => false];
        }, attempts: 5);
    }

    /** @return array{student:Student,replayed:bool} */
    private function receiptResult(StudentEnrollmentReceipt $receipt, bool $replayed): array
    {
        return [
            'student' => Student::query()->findOrFail($receipt->student_id),
            'replayed' => $replayed,
        ];
    }

    /** @param array<string, mixed> $input */
    private function assertSequenceReferences(string $tenantId, array $input): void
    {
        $expected = [
            'STUDENT' => (string) $input['student_number_sequence_id'],
            'HOUSEHOLD' => (string) $input['household_number_sequence_id'],
        ];
        $sequences = DB::table('tenant_number_sequences')
            ->where('tenant_id', $tenantId)
            ->where('scope_type', 'tenant')
            ->where('scope_id', $tenantId)
            ->where('status', 'active')
            ->whereIn('id', array_values($expected))
            ->lockForUpdate()
            ->get(['id', 'sequence_code'])
            ->keyBy('sequence_code');

        foreach ($expected as $code => $id) {
            $sequence = $sequences->get($code);
            if (! is_object($sequence) || (string) $sequence->id !== $id) {
                throw ValidationException::withMessages([
                    strtolower($code).'_number_sequence_id' => "An active tenant {$code} sequence is required.",
                ]);
            }
        }
    }

    /** @param array<string, mixed> $input */
    private function validateInput(array $input): void
    {
        $allowed = [
            'student_number_sequence_id', 'household_number_sequence_id', 'period_key',
            'given_name', 'middle_name', 'family_name', 'date_of_birth', 'gender',
            'student_email', 'student_phone', 'admitted_on', 'household_name',
            'primary_language', 'guardian_given_name', 'guardian_family_name',
            'guardian_email', 'guardian_phone', 'guardian_relationship',
            'guardian_financial_responsibility', 'guardian_can_pick_up',
            'academic_section_id', 'roll_number',
        ];
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                (string) reset($unknown) => 'Unknown or server-owned student enrollment input is not allowed.',
            ]);
        }
        foreach (['student_number_sequence_id', 'household_number_sequence_id', 'academic_section_id'] as $field) {
            if (! isset($input[$field]) || ! is_string($input[$field]) || ! Str::isUuid($input[$field])) {
                throw ValidationException::withMessages([$field => 'A valid UUID is required.']);
            }
        }
        foreach ([
            'given_name' => 100,
            'household_name' => 180,
            'guardian_given_name' => 100,
            'guardian_relationship' => 60,
        ] as $field => $maximum) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($value === '' || mb_strlen($value) > $maximum) {
                throw ValidationException::withMessages([$field => 'A valid bounded value is required.']);
            }
        }
        foreach ([
            'middle_name' => 100,
            'family_name' => 100,
            'gender' => 40,
            'student_email' => 254,
            'student_phone' => 40,
            'primary_language' => 12,
            'guardian_family_name' => 100,
            'guardian_email' => 254,
            'guardian_phone' => 40,
            'roll_number' => 60,
        ] as $field => $maximum) {
            if (isset($input[$field]) && mb_strlen(trim((string) $input[$field])) > $maximum) {
                throw ValidationException::withMessages([$field => 'The value is too long.']);
            }
        }
        foreach (['student_email', 'guardian_email'] as $field) {
            $email = trim((string) ($input[$field] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages([$field => 'A valid email address is required.']);
            }
        }
        foreach (['guardian_financial_responsibility', 'guardian_can_pick_up'] as $field) {
            if (array_key_exists($field, $input) && ! is_bool($input[$field])) {
                throw ValidationException::withMessages([$field => 'A boolean value is required.']);
            }
        }
        $dates = [];
        foreach (['date_of_birth', 'admitted_on'] as $field) {
            $value = (string) ($input[$field] ?? '');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ValidationException::withMessages([$field => 'A valid date is required.']);
            }
            if ($field === 'date_of_birth' && $date >= new DateTimeImmutable('today')) {
                throw ValidationException::withMessages([$field => 'Date of birth must be before today.']);
            }
            $dates[$field] = $date;
        }
        if ($dates['admitted_on'] <= $dates['date_of_birth']) {
            throw ValidationException::withMessages([
                'admitted_on' => 'Admission date must be after the learner date of birth.',
            ]);
        }
        $periodKey = (string) ($input['period_key'] ?? '');
        if (preg_match('/^[0-9A-Z_.-]{4,24}$/', $periodKey) !== 1) {
            throw ValidationException::withMessages(['period_key' => 'The student-number period key is invalid.']);
        }
    }

    /** @param array<string, mixed> $input */
    private function rejectServerOwnedInput(array $input): void
    {
        foreach (['student_number', 'household_number', 'student_id', 'household_id', 'guardian_id', 'enrollment_id'] as $field) {
            if (array_key_exists($field, $input)) {
                throw ValidationException::withMessages([
                    $field => 'Student enrollment identities and numbers are allocated by the server.',
                ]);
            }
        }
    }

    /** @param array<int, mixed> $parts */
    private function normalizedJoinedName(array $parts): string
    {
        $name = implode(' ', array_filter(
            array_map(fn (mixed $part): string => trim((string) $part), $parts),
            fn (string $part): bool => $part !== '',
        ));

        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name));
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeEmail(mixed $email): ?string
    {
        $trimmed = trim((string) ($email ?? ''));

        return $trimmed === '' ? null : Str::lower($trimmed);
    }

    private function normalizePhone(mixed $phone): ?string
    {
        $trimmed = trim((string) ($phone ?? ''));
        if ($trimmed === '') {
            return null;
        }

        return preg_replace('/[^\d+]/', '', $trimmed) ?: null;
    }

    private function rejectScopedReference(): never
    {
        throw ValidationException::withMessages([
            'references' => 'Student enrollment references are unavailable in the active tenant, institution, campus and session.',
        ]);
    }
}
