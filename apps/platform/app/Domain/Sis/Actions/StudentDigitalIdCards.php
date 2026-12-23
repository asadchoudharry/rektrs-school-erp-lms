<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Documents\DigitalIdPdfRenderer;
use App\Domain\Documents\GovernedDocumentOperations;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentIdentityAlias;
use App\Jobs\Documents\RenderDigitalId;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StudentDigitalIdCards
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly GovernedDocumentOperations $documents,
    ) {}

    public static function qrPayload(string $token): string
    {
        return 'rektrs-id:v1:'.$token;
    }

    private function authorizeRead(User $actor): void
    {
        Gate::forUser($actor)->authorize('sis.students.read');
        abort_unless($this->context->institutionId() !== null, 422, 'Institution context is required.');
    }

    private function authorizeIssue(User $actor): void
    {
        $this->authorizeRead($actor);
        Gate::forUser($actor)->authorize('sis.student_id.issue');
    }

    private function authorizePrint(User $actor): void
    {
        $this->authorizeRead($actor);
        Gate::forUser($actor)->authorize('sis.student_id.print');
    }

    private function authorizeQrRelease(User $actor): void
    {
        $this->authorizeRead($actor);
        Gate::forUser($actor)->authorize('sis.student_id.qr.release');
    }

    /** @return array{valid: bool} */
    public function verifyQr(User $actor, string $payload): array
    {
        $this->authorizeRead($actor);
        Gate::forUser($actor)->authorize('sis.student_id.qr.verify');
        if (preg_match('/^rektrs-id:v1:([a-f0-9]{64})$/D', $payload, $matches) !== 1) {
            return ['valid' => false];
        }

        return DB::transaction(function () use ($matches): array {
            $card = DB::table('student_digital_id_cards')
                ->where('tenant_id', $this->context->tenantId())
                ->where('institution_id', $this->context->institutionId())
                ->where('qr_token', $matches[1])
                ->where('status', 'active')
                ->whereNotNull('qr_released_at')
                ->where('valid_until', '>=', now()->toDateString())
                ->first();
            if ($card === null) {
                return ['valid' => false];
            }

            $subject = Student::query()->where('institution_id', $this->context->institutionId())
                ->where('status', 'active')
                ->whereNotIn('id', StudentIdentityAlias::query()->select('alias_student_id'))
                ->whereKey($card->student_id)->exists();

            return ['valid' => $subject];
        });
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    private function student(string $id): Student
    {
        return Student::query()->where('institution_id', $this->context->institutionId())
            ->whereNotIn('id', StudentIdentityAlias::query()->select('alias_student_id'))
            ->where('status', 'active')->lockForUpdate()->findOrFail($id);
    }

    private function template(string $id): object
    {
        $template = DB::table('tenant_document_templates')->where('tenant_id', $this->context->tenantId())
            ->where('document_type', 'student_id')->where('status', 'approved')->where('id', $id)->first();
        if ($template === null || ! in_array('pdf', json_decode($template->allowed_formats, true, 512, JSON_THROW_ON_ERROR), true)) {
            throw ValidationException::withMessages(['template_id' => 'An approved student ID PDF template is required.']);
        }

        return $template;
    }

    /** @return list<object> */
    public function templates(User $actor): array
    {
        $this->authorizeIssue($actor);

        return DB::table('tenant_document_templates')->where('tenant_id', $this->context->tenantId())
            ->where('document_type', 'student_id')->where('status', 'approved')
            ->whereRaw("allowed_formats @> '[\"pdf\"]'::jsonb")
            ->orderBy('id')->get(['id', 'version', 'locale', 'page_profile'])->all();
    }

    /** @return array<string, mixed> */
    public function listing(User $actor): array
    {
        $this->authorizeRead($actor);

        return DB::table('student_digital_id_cards')
            ->leftJoin('students', function ($join): void {
                $join->on('students.id', '=', 'student_digital_id_cards.student_id')
                    ->on('students.tenant_id', '=', 'student_digital_id_cards.tenant_id')
                    ->on('students.institution_id', '=', 'student_digital_id_cards.institution_id');
            })
            ->where('student_digital_id_cards.tenant_id', $this->context->tenantId())
            ->where('student_digital_id_cards.institution_id', $this->context->institutionId())
            ->orderByDesc('student_digital_id_cards.created_at')->orderBy('student_digital_id_cards.id')
            ->paginate(25, [
                'student_digital_id_cards.id', 'student_digital_id_cards.student_id', 'student_digital_id_cards.template_id',
                'student_digital_id_cards.valid_until', 'student_digital_id_cards.status', 'student_digital_id_cards.qr_released_at', 'student_digital_id_cards.created_at',
                DB::raw("concat_ws(' ', students.given_name, students.middle_name, students.family_name) as subject_name"), 'students.student_number as subject_number',
            ])->toArray();
    }

    /** @return array{data: array<string, mixed>, replayed: bool} */
    public function issue(User $actor, string $studentId, string $templateId, string $validUntil, string $key): array
    {
        $this->authorizeIssue($actor);
        $tenant = $this->context->tenantId();
        $institution = $this->context->institutionId();
        $request = hash('sha256', 'student-id|'.$tenant.'|'.$key);
        $fingerprint = hash('sha256', json_encode([$institution, $actor->getKey(), $studentId, $templateId, $validUntil], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $studentId, $templateId, $validUntil, $tenant, $institution, $request, $fingerprint): array {
            $this->lock($request);
            $existing = DB::table('student_digital_id_cards')->where('tenant_id', $tenant)->where('request_hash', $request)->first();
            if ($existing !== null) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, 'Conflicting issuance replay.');

                return ['data' => $this->resource($existing), 'replayed' => true];
            }
            $student = $this->student($studentId);
            $this->lock('student-digital-id-active:'.$tenant.':'.$institution.':'.$studentId);
            $this->template($templateId);
            if ($validUntil < now()->toDateString()) {
                throw ValidationException::withMessages(['valid_until' => 'Validity cannot end in the past.']);
            }
            $id = (string) Str::uuid7();
            $previous = DB::table('student_digital_id_cards')
                ->where('tenant_id', $tenant)
                ->where('institution_id', $institution)
                ->where('student_id', $studentId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($previous !== null) {
                DB::table('student_digital_id_cards')->where('id', $previous->id)->update([
                    'status' => 'replaced',
                    'replaced_at' => now(),
                    'replaced_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $tenant,
                    'actor_id' => $actor->getKey(),
                    'action' => 'sis.student_id.replaced',
                    'aggregate_type' => 'student_digital_id_card',
                    'aggregate_id' => $previous->id,
                    'after' => ['replacement_student_card_id' => $id],
                    'occurred_at' => now(),
                ]);
            }
            $record = [
                'id' => $id,
                'tenant_id' => $tenant,
                'institution_id' => $institution,
                'student_id' => $studentId,
                'template_id' => $templateId,
                'issued_by' => $actor->getKey(),
                'valid_until' => $validUntil,
                'status' => 'active',
                'qr_token' => bin2hex(random_bytes(32)),
                'request_hash' => $request,
                'fingerprint' => $fingerprint,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            DB::table('student_digital_id_cards')->insert($record);
            AuditEvent::query()->create([
                'tenant_id' => $tenant,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.student_id.issued',
                'aggregate_type' => 'student_digital_id_card',
                'aggregate_id' => $id,
                'after' => ['student_id' => $studentId, 'template_id' => $templateId, 'valid_until' => $validUntil, 'status' => 'active', 'replaced_card_id' => $previous?->id],
                'occurred_at' => now(),
            ]);

            return ['data' => $this->resource((object) $record), 'replayed' => false];
        }, attempts: 3);
    }

    /**
     * Release the opaque QR payload only to a separately authorized issuer.
     *
     * @return array{data: array{id: string, qr_payload: string, released_at: string}, replayed: bool}
     */
    public function releaseQr(User $actor, string $cardId, string $key): array
    {
        $this->authorizeQrRelease($actor);
        $tenant = $this->context->tenantId();
        $request = hash('sha256', 'student-id-qr-release|'.$tenant.'|'.$cardId.'|'.$key);

        return DB::transaction(function () use ($actor, $cardId, $tenant, $request): array {
            $this->lock($request);
            $card = DB::table('student_digital_id_cards')
                ->where('tenant_id', $tenant)
                ->where('institution_id', $this->context->institutionId())
                ->where('id', $cardId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($card->status !== 'active' || $card->valid_until < now()->toDateString()) {
                throw ValidationException::withMessages(['card' => 'Only a valid active card may release its QR payload.']);
            }
            if ($card->qr_released_at !== null) {
                abort_unless(
                    hash_equals((string) $card->qr_release_request_hash, $request),
                    409,
                    'The QR payload has already been released under another request.'
                );

                return ['data' => [
                    'id' => $card->id,
                    'qr_payload' => self::qrPayload($card->qr_token),
                    'released_at' => (string) $card->qr_released_at,
                ], 'replayed' => true];
            }
            DB::table('student_digital_id_cards')->where('id', $cardId)->update([
                'qr_released_at' => now(),
                'qr_released_by' => $actor->getKey(),
                'qr_release_request_hash' => $request,
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenant,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.student_id.qr.released',
                'aggregate_type' => 'student_digital_id_card',
                'aggregate_id' => $cardId,
                'after' => ['status' => 'active', 'qr_released_at' => now()->toISOString()],
                'occurred_at' => now(),
            ]);

            return ['data' => [
                'id' => $cardId,
                'qr_payload' => self::qrPayload($card->qr_token),
                'released_at' => now()->toISOString(),
            ], 'replayed' => false];
        }, attempts: 3);
    }

    /**
     * @param  list<string>  $cardIds
     * @return array{data: list<array<string, mixed>>, replayed: bool}
     */
    public function bulkPrint(User $actor, array $cardIds, string $key): array
    {
        $this->authorizePrint($actor);
        if ($cardIds === [] || count($cardIds) > 50 || count(array_unique($cardIds)) !== count($cardIds)) {
            throw ValidationException::withMessages(['card_ids' => 'Select between 1 and 50 distinct cards.']);
        }
        sort($cardIds, SORT_STRING);
        $tenant = $this->context->tenantId();
        $batchKey = hash('sha256', 'student-id-bulk|'.$tenant.'|'.$key);
        $fingerprint = hash('sha256', json_encode([$this->context->institutionId(), $actor->getKey(), $cardIds], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $cardIds, $tenant, $batchKey, $fingerprint): array {
            $this->lock($batchKey);
            $existing = DB::table('student_digital_id_print_batches')->where('tenant_id', $tenant)->where('request_hash', $batchKey)->first();
            if ($existing !== null) {
                abort_unless(hash_equals($existing->fingerprint, $fingerprint), 409, 'Conflicting bulk print replay.');
            } else {
                DB::table('student_digital_id_print_batches')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenant,
                    'request_hash' => $batchKey,
                    'fingerprint' => $fingerprint,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $results = [];
            foreach ($cardIds as $cardId) {
                if ($existing !== null) {
                    $card = DB::table('student_digital_id_cards')->where('tenant_id', $tenant)
                        ->where('institution_id', $this->context->institutionId())
                        ->where('id', $cardId)->lockForUpdate()->firstOrFail();
                    $state = $card->status !== 'active' ? $card->status : ($card->valid_until < now()->toDateString() ? 'expired' : null);
                    if ($state !== null) {
                        $results[] = ['card_id' => $cardId, 'render_id' => null, 'status' => $state];

                        continue;
                    }
                }
                $result = $this->print($actor, $cardId, hash('sha256', $batchKey.'|'.$cardId));
                $results[] = ['card_id' => $cardId, ...$result['data']];
            }

            return ['data' => $results, 'replayed' => $existing !== null];
        }, attempts: 3);
    }

    /** @return array{data: array<string, mixed>, replayed: bool} */
    public function print(User $actor, string $cardId, string $key): array
    {
        $this->authorizePrint($actor);
        $tenant = $this->context->tenantId();
        $request = hash('sha256', 'student-id-print|'.$tenant.'|'.$key);

        return DB::transaction(function () use ($actor, $cardId, $tenant, $request): array {
            $this->lock($request);
            $card = DB::table('student_digital_id_cards')->where('tenant_id', $tenant)
                ->where('institution_id', $this->context->institutionId())->where('id', $cardId)->lockForUpdate()->firstOrFail();
            abort_unless($card->status === 'active' && $card->qr_released_at !== null, 409, 'Only an active card with a released QR can be printed.');
            abort_if($card->valid_until < now()->toDateString(), 422, 'Card validity has ended.');
            $existing = DB::table('student_digital_id_prints')->where('tenant_id', $tenant)->where('request_hash', $request)->first();
            if ($existing !== null) {
                abort_unless($existing->card_id === $cardId && $existing->requested_by === $actor->getKey(), 409, 'Conflicting print replay.');
                $render = DB::table('tenant_document_render_jobs')->where('tenant_id', $tenant)->where('id', $existing->render_id)->firstOrFail();

                return ['data' => ['render_id' => $render->id, 'status' => $render->status], 'replayed' => true];
            }
            $student = $this->student($card->student_id);
            $template = $this->template($card->template_id);
            $payload = [
                'layout' => DigitalIdPdfRenderer::LAYOUT,
                'artwork' => $template->digital_id_artwork ?? 'preskool-blue',
                'name' => trim($student->given_name.' '.$student->middle_name.' '.$student->family_name),
                'institution_name' => DB::table('institutions')->where('tenant_id', $tenant)->where('id', $card->institution_id)->value('name') ?? 'School',
                'subtitle' => 'Student',
                'number' => $student->student_number,
                'valid_until' => $card->valid_until,
                'qr' => self::qrPayload($card->qr_token),
                'layout_checksum' => $template->layout_checksum,
            ];
            $checksum = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $expires = now()->addHour();
            $snapshot = $this->documents->captureStudentIdSnapshotForPrint($actor, [
                'snapshot_key' => 'student-id-'.$request,
                'domain' => 'students',
                'purpose' => 'student_id',
                'data_classification' => 'confidential',
                'subject_scope_hash' => hash('sha256', $tenant.'|'.$card->institution_id.'|'.$card->student_id),
                'query_signature' => hash('sha256', 'student-id-v1'),
                'source_checksum' => $checksum,
                'snapshot_checksum' => $checksum,
                'source_record_count' => 1,
                'frozen_record_count' => 1,
                'captured_at' => now(),
                'expires_at' => $expires,
            ]);
            $render = $this->documents->queueStudentIdRender($actor, [
                'render_key' => 'student-id-'.$request,
                'template_id' => $card->template_id,
                'snapshot_id' => $snapshot['data']->id,
                'output_format' => 'pdf',
                'watermark_policy' => 'none',
                'redaction_policy' => 'role_default',
                'render_input_checksum' => $checksum,
                'expires_at' => $expires,
            ]);
            DB::table('student_digital_id_prints')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenant,
                'card_id' => $cardId,
                'render_id' => $render['data']->id,
                'requested_by' => $actor->getKey(),
                'request_hash' => $request,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('digital_id_render_inputs')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenant,
                'render_id' => $render['data']->id,
                'input_checksum' => $checksum,
                'layout_checksum' => $template->layout_checksum,
                'encrypted_payload' => encrypt(json_encode($payload, JSON_THROW_ON_ERROR)),
                'created_at' => now(),
            ]);
            RenderDigitalId::dispatch($tenant, $card->institution_id, $render['data']->id, 'student')->afterCommit();

            return ['data' => ['render_id' => $render['data']->id, 'status' => $render['data']->status], 'replayed' => false];
        }, attempts: 3);
    }

    /** @return array<string, mixed> */
    private function resource(object $card): array
    {
        return [
            'id' => $card->id,
            'student_id' => $card->student_id,
            'template_id' => $card->template_id,
            'valid_until' => $card->valid_until,
            'status' => $card->status,
        ];
    }
}
