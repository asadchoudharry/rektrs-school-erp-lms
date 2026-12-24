<?php

namespace App\Domain\Admissions\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplicationEvent;
use App\Domain\Admissions\Models\AdmissionEnrollmentConversion;
use App\Domain\Admissions\Support\AdmissionEnrollmentConversionFingerprint;
use App\Domain\Configuration\Support\TenantNumberAllocator;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentLifecycleEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ConvertAcceptedAdmission
{
    public function __construct(
        private readonly AdmissionEnrollmentConversionFingerprint $fingerprint,
        private readonly TenantNumberAllocator $numberAllocator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{conversion:AdmissionEnrollmentConversion,application:AdmissionApplication,household:Household,guardian:Guardian,student:Student,enrollment:Enrollment,family_account:FamilyAccount,replayed:bool}
     */
    public function handle(
        User $actor,
        AdmissionApplication $application,
        array $input,
        string $idempotencyKey,
    ): array {
        Gate::forUser($actor)->authorize('admissions.applications.decide');
        Gate::forUser($actor)->authorize('sis.students.enroll');
        Gate::forUser($actor)->authorize('finance.family_accounts.manage');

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
        $requestKeyHash = hash('sha256', implode('|', [
            'admission.enrollment.convert',
            $tenantId,
            (string) $application->getKey(),
            $idempotencyKey,
        ]));
        $requestFingerprint = $this->fingerprint->hash($input);

        return DB::transaction(function () use (
            $academicSessionId,
            $actor,
            $application,
            $campusId,
            $input,
            $institutionId,
            $requestFingerprint,
            $requestKeyHash,
            $tenantId,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["admission-conversion:{$requestKeyHash}"],
            );

            $lockedApplication = AdmissionApplication::query()
                ->whereKey($application->getKey())
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->first();
            if (
                $lockedApplication === null
                || ($lockedApplication->campus_id !== null && $lockedApplication->campus_id !== $campusId)
            ) {
                $this->rejectScopedReference();
            }

            $existing = AdmissionEnrollmentConversion::query()
                ->where('admission_application_id', $lockedApplication->getKey())
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (
                    ! hash_equals((string) $existing->request_key_hash, $requestKeyHash)
                    || ! hash_equals((string) $existing->request_fingerprint, $requestFingerprint)
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'The admission was converted by a different request; only the exact original replay is allowed.',
                    ]);
                }

                return $this->conversionResult($existing, $lockedApplication, true);
            }

            if (
                $lockedApplication->status === 'enrolled'
                || $lockedApplication->household_id !== null
                || $lockedApplication->converted_student_id !== null
            ) {
                throw ValidationException::withMessages([
                    'application' => 'A legacy or partial admission conversion cannot be safely replayed and requires reconciliation.',
                ]);
            }
            if ($lockedApplication->status !== 'accepted') {
                throw ValidationException::withMessages([
                    'application' => 'Only an accepted application may be converted to enrollment.',
                ]);
            }
            if ($lockedApplication->date_of_birth === null) {
                throw ValidationException::withMessages([
                    'application' => 'The accepted application is missing its persisted date of birth and requires reconciliation.',
                ]);
            }

            $this->assertApplicationNames($lockedApplication, $input);
            $this->assertSequenceReferences($tenantId, $input);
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
                ->select([
                    'academic_sections.id',
                    'academic_sections.academic_class_id',
                    'academic_programs.id as academic_program_id',
                ])
                ->lockForUpdate()
                ->first();
            if (
                $section === null
                || (
                    $lockedApplication->academic_class_id !== null
                    && $lockedApplication->academic_class_id !== $section->academic_class_id
                )
                || (
                    $lockedApplication->academic_program_id !== null
                    && $lockedApplication->academic_program_id !== $section->academic_program_id
                )
            ) {
                $this->rejectScopedReference();
            }

            $normalizedGuardianEmail = $this->normalizeEmail($lockedApplication->guardian_email_encrypted);
            $normalizedGuardianPhone = $this->normalizePhone($lockedApplication->guardian_phone_encrypted);
            if ($normalizedGuardianPhone === null) {
                throw ValidationException::withMessages([
                    'application' => 'The accepted application has no usable guardian phone identity.',
                ]);
            }
            $guardianEmailHash = $normalizedGuardianEmail === null
                ? null
                : hash('sha256', $normalizedGuardianEmail);
            $guardianPhoneHash = hash('sha256', $normalizedGuardianPhone);
            $guardianLockKeys = [
                "guardian-household:phone:{$tenantId}:{$guardianPhoneHash}",
            ];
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
                    $query->where('phone_hash', $guardianPhoneHash);
                    if ($guardianEmailHash !== null) {
                        $query->orWhere('email_hash', $guardianEmailHash);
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
                    'display_name' => $this->householdDisplayName($input),
                    'primary_language' => $input['primary_language'] ?? null,
                    'status' => 'active',
                ]);
                $guardian = Guardian::query()->create([
                    'household_id' => $household->getKey(),
                    'given_name' => trim((string) $input['guardian_given_name']),
                    'family_name' => $this->nullableTrim($input['guardian_family_name'] ?? null),
                    'email_ciphertext' => $normalizedGuardianEmail,
                    'email_hash' => $guardianEmailHash,
                    'phone_ciphertext' => $normalizedGuardianPhone,
                    'phone_hash' => $guardianPhoneHash,
                    'status' => 'active',
                ]);
            } else {
                $expectedGuardianName = $this->normalizedJoinedName([
                    $input['guardian_given_name'],
                    $input['guardian_family_name'] ?? null,
                ]);
                $exactMatches = $guardianMatches->filter(
                    fn (Guardian $guardian): bool => $this->normalizedJoinedName([
                        $guardian->given_name,
                        $guardian->family_name,
                    ]) === $expectedGuardianName,
                );
                $householdIds = $exactMatches->pluck('household_id')->unique()->values();
                if ($exactMatches->count() !== 1 || $householdIds->count() !== 1) {
                    throw ValidationException::withMessages([
                        'guardian' => 'Guardian contact evidence is ambiguous or conflicts with the accepted application.',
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

            $studentIdentityHash = hash('sha256', implode('|', [
                $tenantId,
                $institutionId,
                $this->normalizedJoinedName([
                    $input['student_given_name'],
                    $input['student_middle_name'] ?? null,
                    $input['student_family_name'] ?? null,
                ]),
                $lockedApplication->date_of_birth->toDateString(),
            ]));
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["student-identity:{$studentIdentityHash}"],
            );
            $studentDuplicate = Student::query()
                ->where('institution_id', $institutionId)
                ->where(function ($query) use ($input, $lockedApplication, $studentIdentityHash): void {
                    $query->where('student_identity_hash', $studentIdentityHash)
                        ->orWhere('admission_identity_hash', $studentIdentityHash)
                        ->orWhere(function ($legacyQuery) use ($input, $lockedApplication): void {
                            $legacyQuery
                                ->whereDate('date_of_birth', $lockedApplication->date_of_birth->toDateString())
                                ->whereRaw(
                                    "LOWER(TRIM(CONCAT_WS(' ', given_name, middle_name, family_name))) = ?",
                                    [$this->normalizedJoinedName([
                                        $input['student_given_name'],
                                        $input['student_middle_name'] ?? null,
                                        $input['student_family_name'] ?? null,
                                    ])],
                                );
                        });
                })
                ->lockForUpdate()
                ->exists();
            if ($studentDuplicate) {
                throw ValidationException::withMessages([
                    'student' => 'A matching student already exists and requires duplicate reconciliation.',
                ]);
            }

            $currency = DB::table('tenants')
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->value('currency');
            if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw ValidationException::withMessages([
                    'currency' => 'The active tenant has no valid finance currency.',
                ]);
            }
            $accounts = FamilyAccount::query()
                ->where('institution_id', $institutionId)
                ->where('household_id', $household->getKey())
                ->where('currency', $currency)
                ->where('status', 'active')
                ->lockForUpdate()
                ->limit(2)
                ->get();
            if ($accounts->count() > 1) {
                throw ValidationException::withMessages([
                    'family_account' => 'Multiple active family accounts require reconciliation before enrollment.',
                ]);
            }

            $familyAccountAllocationId = null;
            if ($accounts->isEmpty()) {
                $familyAccountId = (string) Str::uuid7();
                $accountNumber = $this->numberAllocator->allocate(
                    tenantId: $tenantId,
                    sequenceCode: 'FAMILY_ACCOUNT',
                    scopeType: 'tenant',
                    scopeId: $tenantId,
                    aggregateId: $familyAccountId,
                    requestKeyHash: hash('sha256', "{$requestKeyHash}|family-account"),
                    sequenceId: (string) $input['family_account_number_sequence_id'],
                    periodKey: (string) $input['period_key'],
                    label: 'tenant family account',
                );
                $familyAccountAllocationId = $accountNumber['id'];
                $familyAccount = FamilyAccount::query()->create([
                    'id' => $familyAccountId,
                    'institution_id' => $institutionId,
                    'household_id' => $household->getKey(),
                    'account_number' => $accountNumber['rendered_number'],
                    'currency' => $currency,
                    'status' => 'active',
                    'credit_limit_minor' => 0,
                ]);
            } else {
                /** @var FamilyAccount $familyAccount */
                $familyAccount = $accounts->first();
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
            $student = Student::query()->create([
                'id' => $studentId,
                'institution_id' => $institutionId,
                'household_id' => $household->getKey(),
                'admission_identity_hash' => $studentIdentityHash,
                'student_identity_hash' => $studentIdentityHash,
                'student_number' => $studentNumber['rendered_number'],
                'given_name' => trim((string) $input['student_given_name']),
                'middle_name' => $this->nullableTrim($input['student_middle_name'] ?? null),
                'family_name' => $this->nullableTrim($input['student_family_name'] ?? null),
                'date_of_birth' => $lockedApplication->date_of_birth->toDateString(),
                'gender' => null,
                'email_ciphertext' => null,
                'email_hash' => null,
                'phone_ciphertext' => null,
                'phone_hash' => null,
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
                'roll_number' => $input['roll_number'] ?? null,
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
                    'admission_application_id' => $lockedApplication->getKey(),
                    'family_account_id' => $familyAccount->getKey(),
                    'academic_session_id' => $academicSessionId,
                    'academic_section_id' => $section->id,
                ],
                'occurred_at' => now(),
            ]);

            $conversion = AdmissionEnrollmentConversion::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'admission_application_id' => $lockedApplication->getKey(),
                'household_id' => $household->getKey(),
                'guardian_id' => $guardian->getKey(),
                'student_id' => $student->getKey(),
                'enrollment_id' => $enrollment->getKey(),
                'family_account_id' => $familyAccount->getKey(),
                'student_number_allocation_id' => $studentNumber['id'],
                'household_number_allocation_id' => $householdAllocationId,
                'family_account_number_allocation_id' => $familyAccountAllocationId,
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $requestFingerprint,
                'converted_by' => $actor->getKey(),
                'converted_at' => now(),
            ]);

            $lockedApplication->forceFill([
                'household_id' => $household->getKey(),
                'converted_student_id' => $student->getKey(),
                'status' => 'enrolled',
            ])->save();
            AdmissionApplicationEvent::query()->create([
                'admission_application_id' => $lockedApplication->getKey(),
                'from_status' => 'accepted',
                'to_status' => 'enrolled',
                'reason' => 'Atomic admission-to-enrollment conversion completed',
                'evidence' => [
                    'conversion_id' => $conversion->getKey(),
                    'household_id' => $household->getKey(),
                    'student_id' => $student->getKey(),
                    'enrollment_id' => $enrollment->getKey(),
                    'family_account_id' => $familyAccount->getKey(),
                ],
                'actor_id' => $actor->getKey(),
                'occurred_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'admission.application.converted_to_enrollment',
                'aggregate_type' => 'admission_enrollment_conversion',
                'aggregate_id' => $conversion->getKey(),
                'before' => ['application_status' => 'accepted'],
                'after' => [
                    'application_status' => 'enrolled',
                    'student_id' => $student->getKey(),
                    'enrollment_id' => $enrollment->getKey(),
                    'family_account_id' => $familyAccount->getKey(),
                ],
                'metadata' => [
                    'request_key_hash' => $requestKeyHash,
                    'request_fingerprint' => $requestFingerprint,
                    'student_number_allocation_id' => $studentNumber['id'],
                    'household_reused' => $householdAllocationId === null,
                    'family_account_reused' => $familyAccountAllocationId === null,
                ],
                'occurred_at' => now(),
            ]);

            return $this->conversionResult($conversion, $lockedApplication->refresh(), false);
        }, attempts: 5);
    }

    /**
     * @return array{conversion:AdmissionEnrollmentConversion,application:AdmissionApplication,household:Household,guardian:Guardian,student:Student,enrollment:Enrollment,family_account:FamilyAccount,replayed:bool}
     */
    private function conversionResult(
        AdmissionEnrollmentConversion $conversion,
        AdmissionApplication $application,
        bool $replayed,
    ): array {
        return [
            'conversion' => $conversion,
            'application' => $application,
            'household' => Household::query()->findOrFail($conversion->household_id),
            'guardian' => Guardian::query()->findOrFail($conversion->guardian_id),
            'student' => Student::query()->findOrFail($conversion->student_id),
            'enrollment' => Enrollment::query()->findOrFail($conversion->enrollment_id),
            'family_account' => FamilyAccount::query()->findOrFail($conversion->family_account_id),
            'replayed' => $replayed,
        ];
    }

    /** @param array<string, mixed> $input */
    private function assertSequenceReferences(string $tenantId, array $input): void
    {
        $expected = [
            'STUDENT' => (string) $input['student_number_sequence_id'],
            'HOUSEHOLD' => (string) $input['household_number_sequence_id'],
            'FAMILY_ACCOUNT' => (string) $input['family_account_number_sequence_id'],
        ];
        $sequences = DB::table('tenant_number_sequences')
            ->where('tenant_id', $tenantId)
            ->where('scope_type', 'tenant')
            ->where('scope_id', $tenantId)
            ->where('status', 'active')
            ->whereIn('id', array_values($expected))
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
    private function assertApplicationNames(AdmissionApplication $application, array $input): void
    {
        $studentName = $this->normalizedJoinedName([
            $input['student_given_name'],
            $input['student_middle_name'] ?? null,
            $input['student_family_name'] ?? null,
        ]);
        $guardianName = $this->normalizedJoinedName([
            $input['guardian_given_name'],
            $input['guardian_family_name'] ?? null,
        ]);
        if (
            $studentName !== $this->normalizedJoinedName([$application->applicant_name])
            || $guardianName !== $this->normalizedJoinedName([$application->guardian_name])
        ) {
            throw ValidationException::withMessages([
                'names' => 'Structured student and guardian names must exactly match the accepted application.',
            ]);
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

    /** @param array<string, mixed> $input */
    private function householdDisplayName(array $input): string
    {
        $familyName = $this->nullableTrim($input['guardian_family_name'] ?? null);

        return $familyName === null
            ? trim((string) $input['guardian_given_name']).' Household'
            : $familyName.' Family';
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

    /** @param array<string, mixed> $input */
    private function validateInput(array $input): void
    {
        $allowed = [
            'student_number_sequence_id',
            'household_number_sequence_id',
            'family_account_number_sequence_id',
            'period_key',
            'student_given_name',
            'student_middle_name',
            'student_family_name',
            'guardian_given_name',
            'guardian_family_name',
            'guardian_relationship',
            'guardian_financial_responsibility',
            'guardian_can_pick_up',
            'primary_language',
            'academic_section_id',
            'admitted_on',
            'roll_number',
        ];
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                (string) reset($unknown) => 'Unknown or server-owned conversion input is not allowed.',
            ]);
        }

        foreach ([
            'student_number_sequence_id',
            'household_number_sequence_id',
            'family_account_number_sequence_id',
            'academic_section_id',
        ] as $field) {
            if (! isset($input[$field]) || ! is_string($input[$field]) || ! Str::isUuid($input[$field])) {
                throw ValidationException::withMessages([$field => 'A valid UUID is required.']);
            }
        }
        foreach ([
            'student_given_name' => 100,
            'guardian_given_name' => 100,
            'guardian_relationship' => 60,
        ] as $field => $maximum) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($value === '' || mb_strlen($value) > $maximum) {
                throw ValidationException::withMessages([$field => 'A valid bounded value is required.']);
            }
        }
        foreach ([
            'student_middle_name' => 100,
            'student_family_name' => 100,
            'guardian_family_name' => 100,
            'primary_language' => 12,
            'roll_number' => 60,
        ] as $field => $maximum) {
            if (isset($input[$field]) && mb_strlen(trim((string) $input[$field])) > $maximum) {
                throw ValidationException::withMessages([$field => 'The value is too long.']);
            }
        }
        foreach (['guardian_financial_responsibility', 'guardian_can_pick_up'] as $field) {
            if (array_key_exists($field, $input) && ! is_bool($input[$field])) {
                throw ValidationException::withMessages([$field => 'A boolean value is required.']);
            }
        }

        $periodKey = (string) ($input['period_key'] ?? '');
        if (preg_match('/^[0-9A-Z_.-]{4,24}$/', $periodKey) !== 1) {
            throw ValidationException::withMessages(['period_key' => 'The conversion-number period key is invalid.']);
        }
        $admittedOn = (string) ($input['admitted_on'] ?? '');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $admittedOn);
        if ($date === false || $date->format('Y-m-d') !== $admittedOn) {
            throw ValidationException::withMessages(['admitted_on' => 'A valid admission date is required.']);
        }
    }

    /** @param array<string, mixed> $input */
    private function rejectServerOwnedInput(array $input): void
    {
        foreach (['student_number', 'household_number', 'account_number', 'date_of_birth', 'currency', 'household_id', 'student_id', 'family_account_id'] as $field) {
            if (array_key_exists($field, $input)) {
                throw ValidationException::withMessages([
                    $field => 'Conversion identities and numbers are allocated by the server.',
                ]);
            }
        }
    }

    private function rejectScopedReference(): never
    {
        throw ValidationException::withMessages([
            'references' => 'Conversion references are unavailable in the active tenant, institution, campus and session.',
        ]);
    }
}
