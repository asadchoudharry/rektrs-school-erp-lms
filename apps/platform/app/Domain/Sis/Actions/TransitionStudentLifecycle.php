<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentLifecycleEvent;
use App\Domain\Sis\Models\StudentLifecycleOperationReceipt;
use App\Domain\Sis\Support\StudentLifecycleFingerprint;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransitionStudentLifecycle
{
    private const TRANSITIONS = [
        'promotion' => [
            'permission' => 'sis.students.promote',
            'event' => 'promoted',
            'student_status' => 'active',
            'closes_enrollment_as' => 'promoted',
            'creates_enrollment' => true,
            'allowed_student_statuses' => ['active'],
        ],
        'transfer' => [
            'permission' => 'sis.students.transfer',
            'event' => 'transferred',
            'student_status' => 'active',
            'closes_enrollment_as' => 'transferred',
            'creates_enrollment' => true,
            'allowed_student_statuses' => ['active'],
        ],
        'withdrawal' => [
            'permission' => 'sis.students.withdraw',
            'event' => 'withdrawn',
            'student_status' => 'withdrawn',
            'closes_enrollment_as' => 'withdrawn',
            'creates_enrollment' => false,
            'allowed_student_statuses' => ['active'],
        ],
        'graduation' => [
            'permission' => 'sis.students.graduate',
            'event' => 'graduated',
            'student_status' => 'graduated',
            'closes_enrollment_as' => 'graduated',
            'creates_enrollment' => false,
            'allowed_student_statuses' => ['active'],
        ],
        'readmission' => [
            'permission' => 'sis.students.readmit',
            'event' => 'readmitted',
            'student_status' => 'active',
            'closes_enrollment_as' => null,
            'creates_enrollment' => true,
            'allowed_student_statuses' => ['withdrawn'],
        ],
    ];

    public function __construct(
        private readonly StudentLifecycleFingerprint $fingerprint,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{student:Student,replayed:bool}
     */
    public function handle(
        User $actor,
        string $studentId,
        string $transition,
        array $input,
        string $idempotencyKey,
    ): array {
        $definition = self::TRANSITIONS[$transition] ?? throw ValidationException::withMessages([
            'transition' => 'Unsupported student lifecycle transition.',
        ]);

        Gate::forUser($actor)->authorize($definition['permission']);
        $this->validateInput($transition, $input, $idempotencyKey);

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $sourceCampusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);
        $requestKeyHash = hash('sha256', implode('|', [
            'sis.student.lifecycle',
            $tenantId,
            $studentId,
            $idempotencyKey,
        ]));
        $requestFingerprint = $this->fingerprint->hash($transition, $input);

        return DB::transaction(function () use (
            $actor,
            $definition,
            $idempotencyKey,
            $input,
            $institutionId,
            $requestFingerprint,
            $requestKeyHash,
            $sourceCampusId,
            $studentId,
            $tenantId,
            $transition,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["sis-student-lifecycle-request:{$requestKeyHash}"],
            );

            $receipt = StudentLifecycleOperationReceipt::query()
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($receipt !== null) {
                if (
                    ! hash_equals((string) $receipt->request_fingerprint, $requestFingerprint)
                    || $receipt->transition !== $transition
                    || $receipt->institution_id !== $institutionId
                    || $receipt->student_id !== $studentId
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Student lifecycle replay does not match the original command or scope.',
                    ]);
                }

                return [
                    'student' => Student::query()
                        ->where('institution_id', $institutionId)
                        ->findOrFail($receipt->student_id),
                    'replayed' => true,
                ];
            }

            $this->rejectUnverifiableLegacyKey(
                tenantId: $tenantId,
                studentId: $studentId,
                transition: $transition,
                idempotencyKey: $idempotencyKey,
            );

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["sis-student-lifecycle:{$tenantId}:{$studentId}"],
            );

            $student = Student::query()
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->findOrFail($studentId);
            if (! in_array($student->status, $definition['allowed_student_statuses'], true)) {
                throw ValidationException::withMessages([
                    'student' => "The learner's current status does not allow {$transition}.",
                ]);
            }

            $activeEnrollment = Enrollment::query()
                ->where('student_id', $student->getKey())
                ->where('status', 'active')
                ->whereNull('ended_on')
                ->lockForUpdate()
                ->latest('started_on')
                ->first();
            $currentEnrollment = $activeEnrollment;
            if ($transition === 'readmission') {
                if ($activeEnrollment !== null) {
                    throw ValidationException::withMessages([
                        'student' => 'Re-admission requires the learner to have no active enrollment.',
                    ]);
                }
                $currentEnrollment = Enrollment::query()
                    ->where('student_id', $student->getKey())
                    ->whereNotNull('ended_on')
                    ->lockForUpdate()
                    ->latest('ended_on')
                    ->latest('created_at')
                    ->first();
            }

            if ($currentEnrollment === null) {
                throw ValidationException::withMessages([
                    'student' => 'This lifecycle transition requires a prior enrollment.',
                ]);
            }
            if ($currentEnrollment->campus_id !== $sourceCampusId) {
                throw ValidationException::withMessages([
                    'context' => 'The campus context does not own the learner current state.',
                ]);
            }
            if (
                $currentEnrollment->getKey() !== $input['expected_enrollment_id']
                || $currentEnrollment->version !== (int) $input['expected_enrollment_version']
            ) {
                throw ValidationException::withMessages([
                    'expected_enrollment_id' => 'The enrollment precondition is stale; reload the learner before retrying.',
                ]);
            }

            $effectiveOn = (string) $input['effective_on'];
            $comparisonDate = $transition === 'readmission'
                ? $currentEnrollment->ended_on?->format('Y-m-d')
                : $currentEnrollment->started_on?->format('Y-m-d');
            if ($comparisonDate === null || $effectiveOn < $comparisonDate) {
                throw ValidationException::withMessages([
                    'effective_on' => 'The effective date cannot precede the enrollment state being transitioned.',
                ]);
            }

            $before = [
                'student_status' => $student->status,
                'enrollment_id' => $currentEnrollment->getKey(),
                'enrollment_version' => $currentEnrollment->version,
                'campus_id' => $currentEnrollment->campus_id,
                'academic_session_id' => $currentEnrollment->academic_session_id,
                'academic_section_id' => $currentEnrollment->academic_section_id,
            ];

            $target = null;
            if ($definition['creates_enrollment']) {
                $target = $this->validatedTarget(
                    tenantId: $tenantId,
                    institutionId: $institutionId,
                    sourceCampusId: $sourceCampusId,
                    transition: $transition,
                    input: $input,
                );
                $this->assertMeaningfulTarget($transition, $currentEnrollment, $target);
                $this->lockRollNumber(
                    tenantId: $tenantId,
                    target: $target,
                    rollNumber: $input['roll_number'] ?? null,
                );
            }

            if ($definition['closes_enrollment_as'] !== null) {
                $currentEnrollment->update([
                    'status' => $definition['closes_enrollment_as'],
                    'ended_on' => $effectiveOn,
                    'version' => $currentEnrollment->version + 1,
                ]);
            }

            $newEnrollment = null;
            if ($target !== null) {
                $version = ((int) Enrollment::query()
                    ->where('student_id', $student->getKey())
                    ->where('academic_session_id', $target['session_id'])
                    ->max('version')) + 1;

                $newEnrollment = Enrollment::query()->create([
                    'campus_id' => $target['campus_id'],
                    'academic_session_id' => $target['session_id'],
                    'academic_section_id' => $target['section_id'],
                    'student_id' => $student->getKey(),
                    'roll_number' => $this->nullableTrim($input['roll_number'] ?? null),
                    'status' => 'active',
                    'started_on' => $effectiveOn,
                    'version' => $version,
                ]);
            }

            $student->update(['status' => $definition['student_status']]);
            $after = [
                'student_status' => $student->status,
                'enrollment_id' => $newEnrollment?->getKey(),
                'enrollment_version' => $newEnrollment?->version,
                'campus_id' => $newEnrollment?->campus_id,
                'academic_session_id' => $newEnrollment?->academic_session_id,
                'academic_section_id' => $newEnrollment?->academic_section_id,
            ];

            $event = StudentLifecycleEvent::query()->create([
                'student_id' => $student->getKey(),
                'enrollment_id' => $newEnrollment?->getKey() ?? $currentEnrollment->getKey(),
                'actor_id' => $actor->getKey(),
                'event_type' => $definition['event'],
                'reason' => $this->nullableTrim($input['reason'] ?? null),
                'metadata' => [
                    'transition' => $transition,
                    'request_fingerprint' => $requestFingerprint,
                    'before' => $before,
                    'after' => $after,
                ],
                'occurred_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => "sis.student.{$definition['event']}",
                'aggregate_type' => 'student',
                'aggregate_id' => $student->getKey(),
                'before' => $before,
                'after' => $after,
                'metadata' => [
                    'effective_on' => $effectiveOn,
                    'request_key_hash' => $requestKeyHash,
                    'request_fingerprint' => $requestFingerprint,
                ],
                'occurred_at' => now(),
            ]);

            $receiptId = (string) Str::uuid7();
            StudentLifecycleOperationReceipt::query()->create([
                'id' => $receiptId,
                'institution_id' => $institutionId,
                'student_id' => $student->getKey(),
                'transition' => $transition,
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $requestFingerprint,
                'from_enrollment_id' => $currentEnrollment->getKey(),
                'to_enrollment_id' => $newEnrollment?->getKey(),
                'lifecycle_event_id' => $event->getKey(),
                'performed_by' => $actor->getKey(),
                'performed_at' => now(),
            ]);

            DB::table('idempotency_keys')->insert([
                'id' => (string) Str::uuid7(),
                'scope' => "sis.student.lifecycle.{$tenantId}.{$studentId}",
                'key_hash' => hash('sha256', $idempotencyKey),
                'resource_type' => 'student_lifecycle_receipt',
                'resource_id' => $receiptId,
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return ['student' => $student->fresh(), 'replayed' => false];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input */
    private function validateInput(string $transition, array $input, string $idempotencyKey): void
    {
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.',
            ]);
        }
        foreach (['transition', 'student_id', 'request_key_hash', 'request_fingerprint'] as $field) {
            if (array_key_exists($field, $input)) {
                throw ValidationException::withMessages([
                    $field => 'Lifecycle identity and replay fields are controlled by the server.',
                ]);
            }
        }
        $targetFields = ['target_academic_session_id', 'target_academic_section_id', 'roll_number'];
        if (in_array($transition, ['transfer', 'readmission'], true)) {
            $targetFields[] = 'target_campus_id';
        }
        $allowedFields = [
            'expected_enrollment_id',
            'expected_enrollment_version',
            'effective_on',
            'reason',
            ...($transition === 'promotion' || in_array($transition, ['transfer', 'readmission'], true)
                ? $targetFields
                : []),
        ];
        foreach (array_diff(array_keys($input), $allowedFields) as $field) {
            throw ValidationException::withMessages([
                $field => 'This field is not accepted for the requested lifecycle transition.',
            ]);
        }
        foreach (['expected_enrollment_id', 'expected_enrollment_version', 'effective_on'] as $field) {
            if (! array_key_exists($field, $input)) {
                throw ValidationException::withMessages([$field => 'An explicit enrollment precondition is required.']);
            }
        }
        if (! is_string($input['expected_enrollment_id']) || ! Str::isUuid($input['expected_enrollment_id'])) {
            throw ValidationException::withMessages(['expected_enrollment_id' => 'A valid enrollment identifier is required.']);
        }
        if (! is_int($input['expected_enrollment_version']) || $input['expected_enrollment_version'] < 1) {
            throw ValidationException::withMessages(['expected_enrollment_version' => 'A positive enrollment version is required.']);
        }
        $effectiveOn = is_string($input['effective_on'])
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $input['effective_on'])
            : false;
        if ($effectiveOn === false || $effectiveOn->format('Y-m-d') !== $input['effective_on']) {
            throw ValidationException::withMessages(['effective_on' => 'The effective date must use YYYY-MM-DD.']);
        }
        if ($transition !== 'promotion' && $this->nullableTrim($input['reason'] ?? null) === null) {
            throw ValidationException::withMessages(['reason' => 'A reason is required for this transition.']);
        }
        if (isset($input['reason']) && (! is_string($input['reason']) || mb_strlen($input['reason']) > 250)) {
            throw ValidationException::withMessages(['reason' => 'The reason may not exceed 250 characters.']);
        }
        if (isset($input['roll_number']) && (! is_string($input['roll_number']) || mb_strlen($input['roll_number']) > 60)) {
            throw ValidationException::withMessages(['roll_number' => 'The roll number may not exceed 60 characters.']);
        }

        if (in_array($transition, ['promotion', 'transfer', 'readmission'], true)) {
            foreach (['target_academic_session_id', 'target_academic_section_id'] as $field) {
                if (! isset($input[$field]) || ! is_string($input[$field]) || ! Str::isUuid($input[$field])) {
                    throw ValidationException::withMessages([$field => 'A valid target session and section are required.']);
                }
            }
        }
        if (in_array($transition, ['transfer', 'readmission'], true)) {
            if (! isset($input['target_campus_id']) || ! is_string($input['target_campus_id']) || ! Str::isUuid($input['target_campus_id'])) {
                throw ValidationException::withMessages(['target_campus_id' => 'A valid target campus is required.']);
            }
        }
    }

    private function rejectUnverifiableLegacyKey(
        string $tenantId,
        string $studentId,
        string $transition,
        string $idempotencyKey,
    ): void {
        $keyHash = hash('sha256', $idempotencyKey);
        $legacyScopes = [
            "sis.student.lifecycle.{$tenantId}.{$studentId}",
            $transition === 'promotion'
                ? "sis.student.promote.{$tenantId}.{$studentId}"
                : "sis.student.{$transition}.{$tenantId}.{$studentId}",
        ];
        if (DB::table('idempotency_keys')
            ->whereIn('scope', $legacyScopes)
            ->where('key_hash', $keyHash)
            ->lockForUpdate()
            ->exists()) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This legacy lifecycle key has no verifiable command fingerprint and requires reconciliation.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{campus_id:string,session_id:string,section_id:string}
     */
    private function validatedTarget(
        string $tenantId,
        string $institutionId,
        string $sourceCampusId,
        string $transition,
        array $input,
    ): array {
        $targetCampusId = $transition === 'promotion'
            ? $sourceCampusId
            : (string) $input['target_campus_id'];
        $session = DB::table('academic_sessions')
            ->where('tenant_id', $tenantId)
            ->where('id', $input['target_academic_session_id'])
            ->where('institution_id', $institutionId)
            ->where('campus_id', $targetCampusId)
            ->whereIn('status', ['active', 'planning'])
            ->whereDate('starts_on', '<=', (string) $input['effective_on'])
            ->whereDate('ends_on', '>=', (string) $input['effective_on'])
            ->lockForUpdate()
            ->first();
        if ($session === null) {
            $this->rejectScopedReference();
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
            ->where('academic_sections.id', $input['target_academic_section_id'])
            ->where('academic_sections.campus_id', $targetCampusId)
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

        return [
            'campus_id' => $targetCampusId,
            'session_id' => (string) $session->id,
            'section_id' => (string) $section->id,
        ];
    }

    /**
     * @param  array{campus_id:string,session_id:string,section_id:string}  $target
     */
    private function assertMeaningfulTarget(
        string $transition,
        Enrollment $currentEnrollment,
        array $target,
    ): void {
        if ($transition === 'promotion' && $currentEnrollment->academic_session_id === $target['session_id']) {
            throw ValidationException::withMessages([
                'target_academic_session_id' => 'Promotion requires a different academic session.',
            ]);
        }
        if (
            $transition === 'transfer'
            && $currentEnrollment->campus_id === $target['campus_id']
            && $currentEnrollment->academic_session_id === $target['session_id']
            && $currentEnrollment->academic_section_id === $target['section_id']
        ) {
            throw ValidationException::withMessages([
                'target_academic_section_id' => 'Transfer requires a different campus, session or section.',
            ]);
        }
    }

    /**
     * @param  array{campus_id:string,session_id:string,section_id:string}  $target
     */
    private function lockRollNumber(
        string $tenantId,
        array $target,
        mixed $rollNumber,
    ): void {
        $normalizedRollNumber = $this->nullableTrim($rollNumber);
        if ($normalizedRollNumber === null) {
            return;
        }
        $rollIdentity = hash('sha256', implode('|', [
            $tenantId,
            $target['session_id'],
            $target['section_id'],
            mb_strtolower($normalizedRollNumber),
        ]));
        DB::select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            ["enrollment-roll:{$rollIdentity}"],
        );
        if (Enrollment::query()
            ->where('academic_session_id', $target['session_id'])
            ->where('academic_section_id', $target['section_id'])
            ->where('roll_number', $normalizedRollNumber)
            ->where('status', 'active')
            ->whereNull('ended_on')
            ->lockForUpdate()
            ->exists()) {
            throw ValidationException::withMessages([
                'roll_number' => 'This roll number already belongs to an active enrollment.',
            ]);
        }
    }

    private function rejectScopedReference(): never
    {
        throw ValidationException::withMessages([
            'reference' => 'One or more lifecycle references are unavailable in the active tenant and institution scope.',
        ]);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
