<?php

namespace App\Domain\Admissions\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplicationEvent;
use App\Domain\Admissions\Support\AdmissionApplicationRequestFingerprint;
use App\Domain\Configuration\Support\TenantNumberAllocator;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubmitAdmissionApplication
{
    public function __construct(
        private readonly AdmissionApplicationRequestFingerprint $fingerprint,
        private readonly TenantNumberAllocator $numberAllocator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{application:AdmissionApplication,replayed:bool}
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('admissions.applications.create');
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.',
            ]);
        }
        $this->validateServerOwnedInput($input);

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $tenantId = $context->tenantId();
        $scope = "admission.application.submit.{$tenantId}.{$institutionId}";
        $legacyScope = "admission.application.submit.{$tenantId}";
        $legacyKeyHash = hash('sha256', $idempotencyKey);
        $requestKeyHash = hash(
            'sha256',
            implode('|', ['admission.application.submit', $tenantId, $institutionId, $idempotencyKey]),
        );
        $requestFingerprint = $this->fingerprint->hash($input);
        $legacyDuplicateIdentityHash = hash('sha256', implode('|', [
            mb_strtolower(trim((string) $input['applicant_name'])),
            (string) $input['date_of_birth'],
            preg_replace('/\D+/', '', (string) $input['guardian_phone']) ?? '',
        ]));
        $duplicateIdentityHash = $this->duplicateIdentityHash(
            tenantId: $tenantId,
            institutionId: $institutionId,
            applicantName: (string) $input['applicant_name'],
            dateOfBirth: (string) $input['date_of_birth'],
            guardianPhone: (string) $input['guardian_phone'],
        );

        return DB::transaction(function () use (
            $actor,
            $context,
            $duplicateIdentityHash,
            $input,
            $institutionId,
            $legacyDuplicateIdentityHash,
            $legacyKeyHash,
            $legacyScope,
            $requestFingerprint,
            $requestKeyHash,
            $scope,
            $tenantId,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["admission-submit:{$requestKeyHash}"],
            );

            $existing = AdmissionApplication::query()
                ->where('institution_id', $institutionId)
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_fingerprint, $requestFingerprint)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Admission replay payload does not match the original request.',
                    ]);
                }

                return ['application' => $existing, 'replayed' => true];
            }

            $keyReceipt = DB::table('idempotency_keys')
                ->whereIn('scope', [$scope, $legacyScope])
                ->where('key_hash', $legacyKeyHash)
                ->lockForUpdate()
                ->first();
            if ($keyReceipt !== null) {
                throw ValidationException::withMessages([
                    'idempotency_key' => $keyReceipt->scope === $legacyScope
                        ? 'This legacy admission key cannot be safely replayed; use a new key.'
                        : 'This admission replay receipt no longer resolves safely; use a new key.',
                ]);
            }

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["admission-identity:{$duplicateIdentityHash}"],
            );

            $academicProgramId = $this->lockScopedReferences(
                tenantId: $tenantId,
                institutionId: $institutionId,
                campusId: $context->campusId(),
                academicSessionId: $context->academicSessionId(),
                input: $input,
            );

            $possibleDuplicate = AdmissionApplication::query()
                ->where('institution_id', $institutionId)
                ->where(function ($query) use (
                    $duplicateIdentityHash,
                    $legacyDuplicateIdentityHash,
                ): void {
                    $query
                        ->where('duplicate_identity_hash', $duplicateIdentityHash)
                        ->orWhere('duplicate_fingerprint->identity', $duplicateIdentityHash)
                        ->orWhere('duplicate_fingerprint->identity', $legacyDuplicateIdentityHash);
                })
                ->whereNotIn('status', ['rejected', 'withdrawn'])
                ->lockForUpdate()
                ->exists();

            if ($possibleDuplicate) {
                throw ValidationException::withMessages([
                    'applicant_name' => 'A possible duplicate application requires admissions review.',
                ]);
            }

            $applicationId = (string) Str::uuid7();
            $numberAllocation = $this->numberAllocator->allocate(
                tenantId: $tenantId,
                sequenceCode: 'ADMISSION_APPLICATION',
                scopeType: 'institution',
                scopeId: $institutionId,
                aggregateId: $applicationId,
                requestKeyHash: $requestKeyHash,
                sequenceId: (string) $input['number_sequence_id'],
                periodKey: (string) $input['period_key'],
                label: 'institution admission application',
            );

            $application = AdmissionApplication::query()->create([
                'id' => $applicationId,
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'number_allocation_id' => $numberAllocation['id'],
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $requestFingerprint,
                'duplicate_identity_hash' => $duplicateIdentityHash,
                'admission_campaign_id' => $input['admission_campaign_id'] ?? null,
                'academic_program_id' => $academicProgramId,
                'academic_class_id' => $input['academic_class_id'] ?? null,
                'application_number' => $numberAllocation['rendered_number'],
                'applicant_name' => $input['applicant_name'],
                'date_of_birth' => $input['date_of_birth'],
                'guardian_name' => $input['guardian_name'],
                'guardian_email_encrypted' => $input['guardian_email'] ?? null,
                'guardian_phone_encrypted' => $input['guardian_phone'],
                'source' => $input['source'] ?? 'online',
                'status' => 'submitted',
                'document_checklist' => $input['document_checklist'] ?? [],
                'duplicate_fingerprint' => ['identity' => $duplicateIdentityHash],
                'submitted_at' => now(),
                'submitted_by' => $actor->getKey(),
            ]);

            AdmissionApplicationEvent::query()->create([
                'admission_application_id' => $application->getKey(),
                'from_status' => null,
                'to_status' => 'submitted',
                'reason' => 'Application received',
                'evidence' => [
                    'number_allocation_id' => $numberAllocation['id'],
                    'source' => $application->source,
                ],
                'actor_id' => $actor->getKey(),
                'occurred_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'admission.application.submitted',
                'aggregate_type' => 'admission_application',
                'aggregate_id' => $application->getKey(),
                'after' => [
                    'application_number' => $application->application_number,
                    'status' => $application->status,
                    'source' => $application->source,
                ],
                'metadata' => [
                    'duplicate_identity_hash' => $duplicateIdentityHash,
                    'idempotency_key_hash' => $legacyKeyHash,
                    'number_allocation_id' => $numberAllocation['id'],
                    'request_fingerprint' => $requestFingerprint,
                    'request_key_hash' => $requestKeyHash,
                ],
            ]);

            DB::table('idempotency_keys')->insert([
                'id' => (string) Str::uuid7(),
                'scope' => $scope,
                'key_hash' => $legacyKeyHash,
                'resource_type' => AdmissionApplication::class,
                'resource_id' => $application->getKey(),
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return ['application' => $application, 'replayed' => false];
        }, attempts: 5);
    }

    /** @param array<string, mixed> $input */
    private function lockScopedReferences(
        string $tenantId,
        string $institutionId,
        ?string $campusId,
        ?string $academicSessionId,
        array $input,
    ): ?string {
        if (isset($input['admission_campaign_id'])) {
            $campaign = DB::table('admission_campaigns')
                ->where('tenant_id', $tenantId)
                ->where('institution_id', $institutionId)
                ->where('id', $input['admission_campaign_id'])
                ->when(
                    $academicSessionId !== null,
                    fn ($query) => $query->where('academic_session_id', $academicSessionId),
                )
                ->when(
                    $campusId !== null,
                    fn ($query) => $query->where(
                        fn ($campusQuery) => $campusQuery
                            ->whereNull('campus_id')
                            ->orWhere('campus_id', $campusId),
                    ),
                )
                ->lockForUpdate()
                ->first();
            if ($campaign === null) {
                throw ValidationException::withMessages([
                    'admission_campaign_id' => 'Admission campaign is unavailable in the active institution, campus and session.',
                ]);
            }
        }

        $academicProgramId = isset($input['academic_program_id'])
            ? (string) $input['academic_program_id']
            : null;
        if ($academicProgramId !== null) {
            $program = DB::table('academic_programs')
                ->where('tenant_id', $tenantId)
                ->where('institution_id', $institutionId)
                ->where('id', $academicProgramId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($program === null) {
                throw ValidationException::withMessages([
                    'academic_program_id' => 'Academic program is unavailable in the active institution.',
                ]);
            }
        }

        if (isset($input['academic_class_id'])) {
            $class = DB::table('academic_classes')
                ->join('academic_programs', 'academic_programs.id', '=', 'academic_classes.academic_program_id')
                ->where('academic_classes.tenant_id', $tenantId)
                ->where('academic_programs.tenant_id', $tenantId)
                ->where('academic_programs.institution_id', $institutionId)
                ->where('academic_classes.id', $input['academic_class_id'])
                ->where('academic_classes.status', 'active')
                ->where('academic_programs.status', 'active')
                ->select('academic_classes.academic_program_id')
                ->lockForUpdate()
                ->first();
            if (
                $class === null
                || ($academicProgramId !== null && $academicProgramId !== $class->academic_program_id)
            ) {
                throw ValidationException::withMessages([
                    'academic_class_id' => 'Academic class is unavailable or does not belong to the selected institution program.',
                ]);
            }
            $academicProgramId ??= (string) $class->academic_program_id;
        }

        return $academicProgramId;
    }

    private function duplicateIdentityHash(
        string $tenantId,
        string $institutionId,
        string $applicantName,
        string $dateOfBirth,
        string $guardianPhone,
    ): string {
        return hash('sha256', implode('|', [
            $tenantId,
            $institutionId,
            mb_strtolower(trim($applicantName)),
            $dateOfBirth,
            preg_replace('/\D+/', '', $guardianPhone) ?? '',
        ]));
    }

    /** @param array<string, mixed> $input */
    private function validateServerOwnedInput(array $input): void
    {
        if (array_key_exists('application_number', $input)) {
            throw ValidationException::withMessages([
                'application_number' => 'Application numbers are allocated by the server.',
            ]);
        }

        $periodKey = (string) ($input['period_key'] ?? '');
        if (preg_match('/^[0-9A-Z_.-]{4,24}$/', $periodKey) !== 1) {
            throw ValidationException::withMessages([
                'period_key' => 'The admission-number period key is invalid.',
            ]);
        }

        $dateOfBirth = (string) ($input['date_of_birth'] ?? '');
        if (
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateOfBirth) !== 1
            || $dateOfBirth >= now()->toDateString()
        ) {
            throw ValidationException::withMessages([
                'date_of_birth' => 'Date of birth must use a valid YYYY-MM-DD date.',
            ]);
        }
        [$year, $month, $day] = array_map('intval', explode('-', $dateOfBirth));
        if (! checkdate($month, $day, $year)) {
            throw ValidationException::withMessages([
                'date_of_birth' => 'Date of birth must use a valid YYYY-MM-DD date.',
            ]);
        }
    }
}
