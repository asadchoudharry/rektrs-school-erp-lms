<?php

namespace App\Domain\Documents;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedDocumentOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function stageTemplate(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.documents.templates.manage');

        $artwork = $input['digital_id_artwork'] ?? null;
        if ($artwork !== null && (! in_array($input['document_type'], ['student_id', 'staff_id'], true)
            || ! in_array($artwork, DigitalIdPdfRenderer::ARTWORK, true))) {
            throw ValidationException::withMessages(['digital_id_artwork' => 'Select a supported digital ID artwork.']);
        }
        if ($artwork !== null) {
            $input['layout_checksum'] = hash('sha256', DigitalIdPdfRenderer::LAYOUT.'|'.$artwork);
        }

        return DB::transaction(function () use ($actor, $input, $artwork): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['template_key']);
            $existing = DB::table('tenant_document_templates')
                ->where('tenant_id', $tenantId)
                ->where('template_key_hash', $keyHash)
                ->where('version', $input['version'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->layout_checksum !== $input['layout_checksum']
                    || $existing->policy_checksum !== $input['policy_checksum']
                    || $existing->digital_id_artwork !== $artwork) {
                    throw ValidationException::withMessages([
                        'template_key' => 'Template version replay has a different layout or policy checksum.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_document_templates')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'template_key_hash' => $keyHash,
                'version' => $input['version'],
                'document_type' => $input['document_type'],
                'locale' => $input['locale'],
                'page_profile' => $input['page_profile'],
                'allowed_formats' => json_encode(array_values($input['allowed_formats']), JSON_THROW_ON_ERROR),
                'required_fields' => json_encode(array_values($input['required_fields']), JSON_THROW_ON_ERROR),
                'layout_checksum' => $input['layout_checksum'],
                'digital_id_artwork' => $artwork,
                'policy_checksum' => $input['policy_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'staged',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.template.staged', 'tenant_document_template', $id, $input['layout_checksum']);

            return [
                'data' => DB::table('tenant_document_templates')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function approveTemplate(User $actor, string $templateId, string $evidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.documents.release.approve');

        return DB::transaction(function () use ($actor, $templateId, $evidenceChecksum): object {
            $template = DB::table('tenant_document_templates')->where('id', $templateId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($template->status !== 'staged' || hash_equals($template->requested_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'template' => 'A staged document template requires a different authorized approver.',
                ]);
            }
            DB::table('tenant_document_templates')->where('id', $templateId)->update([
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $evidenceChecksum,
                'status' => 'approved',
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.template.approved', 'tenant_document_template', $templateId, $evidenceChecksum);

            return DB::table('tenant_document_templates')->where('id', $templateId)->first();
        }, attempts: 3);
    }

    public function captureSnapshot(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.documents.snapshots.capture');

        return $this->persistSnapshot($actor, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function captureStudentIdSnapshotForPrint(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('sis.student_id.print');
        if (($input['domain'] ?? null) !== 'students' || ($input['purpose'] ?? null) !== 'student_id') {
            throw ValidationException::withMessages(['purpose' => 'Only student ID snapshots are permitted.']);
        }

        return $this->persistSnapshot($actor, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function captureStaffIdSnapshotForPrint(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.staff_id.print');
        if (($input['domain'] ?? null) !== 'hr' || ($input['purpose'] ?? null) !== 'staff_id') {
            throw ValidationException::withMessages(['purpose' => 'Only staff ID snapshots are permitted.']);
        }

        return $this->persistSnapshot($actor, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function persistSnapshot(User $actor, array $input): array
    {
        return DB::transaction(function () use ($actor, $input): array {
            if ($input['source_record_count'] !== $input['frozen_record_count']) {
                throw ValidationException::withMessages([
                    'frozen_record_count' => 'A document snapshot must freeze the exact source record count.',
                ]);
            }
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['snapshot_key']);
            $existing = DB::table('tenant_document_snapshots')
                ->where('tenant_id', $tenantId)
                ->where('snapshot_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->snapshot_checksum !== $input['snapshot_checksum']) {
                    throw ValidationException::withMessages([
                        'snapshot_key' => 'Snapshot replay has a different frozen checksum.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_document_snapshots')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'snapshot_key_hash' => $keyHash,
                'domain' => $input['domain'],
                'purpose' => $input['purpose'],
                'data_classification' => $input['data_classification'],
                'subject_scope_hash' => $input['subject_scope_hash'],
                'query_signature' => $input['query_signature'],
                'source_checksum' => $input['source_checksum'],
                'snapshot_checksum' => $input['snapshot_checksum'],
                'source_record_count' => $input['source_record_count'],
                'frozen_record_count' => $input['frozen_record_count'],
                'captured_by_hash' => $this->actorHash($actor),
                'captured_at' => $input['captured_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.snapshot.frozen', 'tenant_document_snapshot', $id, $input['snapshot_checksum']);

            return [
                'data' => DB::table('tenant_document_snapshots')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function queueRender(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.documents.renders.queue');

        return $this->persistRender($actor, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function queueStudentIdRender(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('sis.student_id.print');
        $template = DB::table('tenant_document_templates')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('id', $input['template_id'])
            ->where('document_type', 'student_id')->firstOrFail();
        $snapshot = DB::table('tenant_document_snapshots')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('id', $input['snapshot_id'])
            ->where('domain', 'students')->where('purpose', 'student_id')->firstOrFail();
        if ($input['output_format'] !== 'pdf' || $template->status !== 'approved' || $snapshot->snapshot_checksum !== $input['render_input_checksum']) {
            throw ValidationException::withMessages(['render' => 'Student ID render evidence is incompatible.']);
        }

        return $this->persistRender($actor, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function queueStaffIdRender(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.staff_id.print');
        $template = DB::table('tenant_document_templates')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('id', $input['template_id'])
            ->where('document_type', 'staff_id')->firstOrFail();
        $snapshot = DB::table('tenant_document_snapshots')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('id', $input['snapshot_id'])
            ->where('domain', 'hr')->where('purpose', 'staff_id')->firstOrFail();
        if ($input['output_format'] !== 'pdf' || $template->status !== 'approved' || $snapshot->snapshot_checksum !== $input['render_input_checksum']) {
            throw ValidationException::withMessages(['render' => 'Staff ID render evidence is incompatible.']);
        }

        return $this->persistRender($actor, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function persistRender(User $actor, array $input): array
    {
        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $template = DB::table('tenant_document_templates')
                ->where('id', $input['template_id'])
                ->where('status', 'approved')
                ->firstOrFail();
            $snapshot = DB::table('tenant_document_snapshots')->where('id', $input['snapshot_id'])->firstOrFail();
            $allowedFormats = json_decode($template->allowed_formats, true, 512, JSON_THROW_ON_ERROR);
            if (! in_array($input['output_format'], $allowedFormats, true)
                || now()->greaterThanOrEqualTo($snapshot->expires_at)) {
                throw ValidationException::withMessages([
                    'render' => 'Rendering requires an approved compatible template and an unexpired frozen snapshot.',
                ]);
            }
            $keyHash = $this->hash($input['render_key']);
            $existing = DB::table('tenant_document_render_jobs')
                ->where('tenant_id', $tenantId)
                ->where('render_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->render_input_checksum !== $input['render_input_checksum']
                    || $existing->template_id !== $input['template_id']
                    || $existing->snapshot_id !== $input['snapshot_id']) {
                    throw ValidationException::withMessages([
                        'render_key' => 'Render replay has conflicting template, snapshot, or input evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_document_render_jobs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'template_id' => $input['template_id'],
                'snapshot_id' => $input['snapshot_id'],
                'render_key_hash' => $keyHash,
                'output_format' => $input['output_format'],
                'watermark_policy' => $input['watermark_policy'],
                'redaction_policy' => $input['redaction_policy'],
                'render_input_checksum' => $input['render_input_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'queued',
                'queued_at' => now(),
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.render.queued', 'tenant_document_render_job', $id, $input['render_input_checksum']);

            return [
                'data' => DB::table('tenant_document_render_jobs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function recordArtifact(User $actor, string $renderId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.documents.renders.complete');

        return DB::transaction(function () use ($actor, $renderId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $render = DB::table('tenant_document_render_jobs')->where('id', $renderId)->lockForUpdate()->firstOrFail();
            if (! in_array($render->status, ['queued', 'rendered'], true) || now()->greaterThanOrEqualTo($render->expires_at)) {
                throw ValidationException::withMessages([
                    'render' => 'Only an unexpired queued render can create an artifact.',
                ]);
            }
            $keyHash = $this->hash($input['artifact_key']);
            $existing = DB::table('tenant_document_artifacts')
                ->where('tenant_id', $tenantId)
                ->where('artifact_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->content_checksum !== $input['content_checksum']) {
                    throw ValidationException::withMessages([
                        'artifact_key' => 'Artifact replay has a different content checksum.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_document_artifacts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'render_job_id' => $renderId,
                'artifact_key_hash' => $keyHash,
                'object_key_hash' => $input['object_key_hash'],
                'content_checksum' => $input['content_checksum'],
                'verification_hash' => $input['verification_hash'],
                'media_type' => $input['media_type'],
                'byte_size' => $input['byte_size'],
                'page_count' => $input['page_count'],
                'row_count' => $input['row_count'],
                'status' => 'quarantined',
                'rendered_by_hash' => $this->actorHash($actor),
                'rendered_at' => $input['rendered_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_document_render_jobs')->where('id', $renderId)->update([
                'status' => 'rendered',
                'completed_at' => $input['rendered_at'],
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.artifact.rendered', 'tenant_document_artifact', $id, $input['content_checksum']);

            return [
                'data' => DB::table('tenant_document_artifacts')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function approveRelease(User $actor, string $artifactId, string $evidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.documents.release.approve');

        return DB::transaction(function () use ($actor, $artifactId, $evidenceChecksum): object {
            $artifact = DB::table('tenant_document_artifacts')->where('id', $artifactId)->lockForUpdate()->firstOrFail();
            $render = DB::table('tenant_document_render_jobs')->where('id', $artifact->render_job_id)->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($artifact->status !== 'quarantined'
                || now()->greaterThanOrEqualTo($artifact->expires_at)
                || hash_equals($render->requested_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'artifact' => 'Release requires a quarantined, unexpired artifact and a different approver.',
                ]);
            }
            DB::table('tenant_document_release_approvals')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantContext->tenantId(),
                'artifact_id' => $artifactId,
                'artifact_checksum' => $artifact->content_checksum,
                'requested_by_hash' => $render->requested_by_hash,
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $evidenceChecksum,
                'approved_at' => now(),
                'created_at' => now(),
            ]);
            DB::table('tenant_document_artifacts')->where('id', $artifactId)->update([
                'status' => 'released',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.artifact.released', 'tenant_document_artifact', $artifactId, $evidenceChecksum);

            return DB::table('tenant_document_artifacts')->where('id', $artifactId)->first();
        }, attempts: 3);
    }

    public function recordDelivery(User $actor, string $artifactId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.documents.deliveries.record');

        return DB::transaction(function () use ($actor, $artifactId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $artifact = DB::table('tenant_document_artifacts')->where('id', $artifactId)->lockForUpdate()->firstOrFail();
            if ($artifact->status !== 'released' || now()->greaterThanOrEqualTo($artifact->expires_at)) {
                throw ValidationException::withMessages([
                    'artifact' => 'Only a released, unexpired artifact can be delivered or printed.',
                ]);
            }
            $keyHash = $this->hash($input['delivery_key']);
            $existing = DB::table('tenant_document_delivery_receipts')
                ->where('tenant_id', $tenantId)
                ->where('delivery_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->provider_receipt_hash !== $input['provider_receipt_hash']) {
                    throw ValidationException::withMessages([
                        'delivery_key' => 'Delivery replay has a different provider receipt.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_document_delivery_receipts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'artifact_id' => $artifactId,
                'delivery_key_hash' => $keyHash,
                'channel' => $input['channel'],
                'destination_hash' => $input['destination_hash'],
                'provider_receipt_hash' => $input['provider_receipt_hash'],
                'copy_count' => $input['copy_count'],
                'status' => 'delivered',
                'delivered_by_hash' => $this->actorHash($actor),
                'delivered_at' => $input['delivered_at'],
                'created_at' => now(),
            ]);
            $this->receipt($actor, 'document.delivery.recorded', 'tenant_document_artifact', $artifactId, $input['provider_receipt_hash']);

            return [
                'data' => DB::table('tenant_document_delivery_receipts')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function revokeArtifact(User $actor, string $artifactId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.documents.release.revoke');

        return DB::transaction(function () use ($actor, $artifactId, $input): object {
            $artifact = DB::table('tenant_document_artifacts')->where('id', $artifactId)->lockForUpdate()->firstOrFail();
            if ($artifact->status !== 'released'
                || hash_equals($input['requested_by_hash'], $input['verified_by_hash'])) {
                throw ValidationException::withMessages([
                    'revocation' => 'Revocation requires a released artifact and separate request and verification actors.',
                ]);
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_document_revocations')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'artifact_id' => $artifactId,
                'revocation_key_hash' => $this->hash($input['revocation_key']),
                'reason_checksum' => $input['reason_checksum'],
                'requested_by_hash' => $input['requested_by_hash'],
                'verified_by_hash' => $input['verified_by_hash'],
                'evidence_checksum' => $input['evidence_checksum'],
                'revoked_at' => $input['revoked_at'],
                'created_at' => now(),
            ]);
            DB::table('tenant_document_artifacts')->where('id', $artifactId)->update([
                'status' => 'revoked',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.artifact.revoked', 'tenant_document_artifact', $artifactId, $input['evidence_checksum']);

            return DB::table('tenant_document_revocations')->where('id', $id)->first();
        }, attempts: 3);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.documents.reconcile');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['run_key']);
            $existing = DB::table('tenant_document_reconciliation_runs')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Document reconciliation replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $snapshotRecords = (int) DB::table('tenant_document_snapshots')->sum('frozen_record_count');
            $artifactCount = DB::table('tenant_document_artifacts')->count();
            $releasedCount = DB::table('tenant_document_release_approvals')->count();
            $deliveryCount = DB::table('tenant_document_delivery_receipts')->count();
            $revokedCount = DB::table('tenant_document_revocations')->count();
            $passed = $snapshotRecords === $input['snapshot_record_count']
                && $input['snapshot_record_count'] === $input['rendered_record_count']
                && $artifactCount === $input['artifact_count']
                && $releasedCount === $input['released_artifact_count']
                && $deliveryCount === $input['delivery_receipt_count']
                && $revokedCount === $input['revoked_artifact_count']
                && $input['control_count'] === $input['passed_control_count']
                && $input['blocking_item_count'] === 0;
            $id = (string) Str::uuid7();
            DB::table('tenant_document_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key_hash' => $keyHash,
                'snapshot_record_count' => $input['snapshot_record_count'],
                'rendered_record_count' => $input['rendered_record_count'],
                'artifact_count' => $input['artifact_count'],
                'released_artifact_count' => $input['released_artifact_count'],
                'delivery_receipt_count' => $input['delivery_receipt_count'],
                'revoked_artifact_count' => $input['revoked_artifact_count'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'snapshot_control_checksum' => $input['snapshot_control_checksum'],
                'artifact_control_checksum' => $input['artifact_control_checksum'],
                'delivery_control_checksum' => $input['delivery_control_checksum'],
                'report_checksum' => $input['report_checksum'],
                'status' => $passed ? 'passed' : 'blocked',
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'document.reconciliation.recorded', 'tenant_document_reconciliation', $id, $input['report_checksum']);

            return [
                'data' => DB::table('tenant_document_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', implode('|', [
            $this->tenantContext->tenantId(),
            (string) $actor->getKey(),
            (string) $actor->email_verified_at?->getTimestamp(),
        ]));
    }

    private function hash(string $value): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$value);
    }

    private function receipt(
        User $actor,
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        string $evidenceChecksum,
    ): void {
        DB::table('tenant_document_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $evidenceChecksum,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
