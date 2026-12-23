<?php

namespace App\Jobs\Documents;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Documents\DigitalIdPdfRenderer;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class RenderDigitalId implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly string $renderId,
        public readonly string $kind,
    ) {
        $this->onQueue('default');
    }

    public function handle(TenantContext $context, PostgresTenantScope $scope, DigitalIdPdfRenderer $renderer): void
    {
        $context->initialize($this->tenantId, $this->institutionId);
        $scope->activate($this->tenantId);

        try {
            $this->renderWithinScope($renderer);
        } finally {
            $scope->clear();
            $context->clear();
        }
    }

    public function renderWithinScope(DigitalIdPdfRenderer $renderer): void
    {
        if (! in_array($this->kind, ['student', 'staff'], true)) {
            throw new \InvalidArgumentException('Invalid card type.');
        }

        DB::transaction(function () use ($renderer): void {
            $render = DB::table('tenant_document_render_jobs')->where('tenant_id', $this->tenantId)
                ->where('id', $this->renderId)->lockForUpdate()->firstOrFail();
            if ($render->status !== 'queued' || now()->greaterThanOrEqualTo($render->expires_at)) {
                return;
            }
            $print = DB::table($this->kind.'_digital_id_prints')->where('tenant_id', $this->tenantId)
                ->where('render_id', $this->renderId)->firstOrFail();
            $card = DB::table($this->kind.'_digital_id_cards')->where('tenant_id', $this->tenantId)
                ->where('institution_id', $this->institutionId)->where('id', $print->card_id)->lockForUpdate()->firstOrFail();
            $input = DB::table('digital_id_render_inputs')->where('tenant_id', $this->tenantId)
                ->where('render_id', $this->renderId)->firstOrFail();
            $template = DB::table('tenant_document_templates')->where('tenant_id', $this->tenantId)
                ->where('id', $card->template_id)->where('status', 'approved')->firstOrFail();
            $subjectId = $this->kind === 'student' ? $card->student_id : $card->employee_id;
            $subjectActive = DB::table($this->kind === 'student' ? 'students' : 'employees')
                ->where('tenant_id', $this->tenantId)->where('institution_id', $this->institutionId)
                ->where('id', $subjectId)->where('status', 'active')->exists();

            if ($card->status !== 'active' || $card->qr_released_at === null || $card->valid_until < now()->toDateString()
                || ! $subjectActive || $render->template_id !== $card->template_id
                || $template->document_type !== $this->kind.'_id' || $render->output_format !== 'pdf'
                || ! hash_equals($input->input_checksum, $render->render_input_checksum)
                || ! hash_equals($input->layout_checksum, $template->layout_checksum)) {
                return;
            }

            $payload = json_decode(decrypt($input->encrypted_payload), true, 512, JSON_THROW_ON_ERROR);
            if (($payload['artwork'] ?? 'preskool-blue') !== ($template->digital_id_artwork ?? 'preskool-blue')
                || $payload['layout'] !== DigitalIdPdfRenderer::LAYOUT
                || ! hash_equals($input->input_checksum, hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)))
                || ! hash_equals($payload['qr'], 'rektrs-id:v1:'.$card->qr_token)) {
                throw new \RuntimeException('Digital ID frozen input mismatch.');
            }
            $pdf = $renderer->render($payload['name'], $payload['number'], $this->kind, $payload['valid_until'], $payload['qr'], $payload['artwork'] ?? 'preskool-blue', $payload['institution_name'] ?? 'School', $payload['subtitle'] ?? '');
            $checksum = hash('sha256', $pdf);
            $path = 'digital-id/'.$this->tenantId.'/'.$this->renderId.'.pdf';
            Storage::disk('local')->put($path, $pdf);
            $artifactId = (string) Str::uuid7();
            DB::table('tenant_document_artifacts')->insert([
                'id' => $artifactId,
                'tenant_id' => $this->tenantId,
                'render_job_id' => $this->renderId,
                'artifact_key_hash' => hash('sha256', $this->tenantId.'|digital-id|'.$this->renderId),
                'object_key_hash' => hash('sha256', $path),
                'content_checksum' => $checksum,
                'verification_hash' => hash('sha256', $artifactId.'|'.$checksum),
                'media_type' => 'application/pdf',
                'byte_size' => strlen($pdf),
                'page_count' => 1,
                'status' => 'quarantined',
                'rendered_by_hash' => hash('sha256', 'digital-id-worker-v1'),
                'rendered_at' => now(),
                'expires_at' => $render->expires_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_document_render_jobs')->where('id', $this->renderId)->update([
                'status' => 'rendered',
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_document_audit_receipts')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantId,
                'event_type' => 'document.artifact.rendered',
                'aggregate_type' => 'tenant_document_artifact',
                'aggregate_id' => $artifactId,
                'actor_hash' => hash('sha256', 'digital-id-worker-v1'),
                'evidence_checksum' => $checksum,
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
        }, attempts: 3);
    }
}
