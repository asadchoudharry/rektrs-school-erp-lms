<?php

namespace App\Domain\Documents;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

final class DownloadDigitalId
{
    public function __construct(private readonly TenantContext $context) {}

    public function download(User $actor, string $kind, string $cardId, string $renderId): string
    {
        abort_unless(in_array($kind, ['student', 'staff'], true), 404);
        Gate::forUser($actor)->authorize($kind === 'student' ? 'sis.students.read' : 'operations.people.read');
        Gate::forUser($actor)->authorize($kind === 'student' ? 'sis.student_id.print' : 'operations.staff_id.print');
        abort_unless($this->context->institutionId() !== null, 422);
        $tenant = $this->context->tenantId();

        return DB::transaction(function () use ($kind, $cardId, $renderId, $tenant): string {
            $card = DB::table($kind.'_digital_id_cards')->where('tenant_id', $tenant)
                ->where('institution_id', $this->context->institutionId())->where('id', $cardId)->lockForUpdate()->firstOrFail();
            abort_unless($card->status === 'active' && $card->qr_released_at !== null && $card->valid_until >= now()->toDateString(), 409);
            $subjectId = $kind === 'student' ? $card->student_id : $card->employee_id;
            $subject = DB::table($kind === 'student' ? 'students' : 'employees')->where('tenant_id', $tenant)
                ->where('institution_id', $this->context->institutionId())->where('id', $subjectId)->where('status', 'active');
            if ($kind === 'student') {
                $subject->whereNotIn('id', DB::table('student_identity_aliases')->select('alias_student_id'));
            }
            abort_unless($subject->exists(), 409);
            DB::table($kind.'_digital_id_prints')->where('tenant_id', $tenant)->where('card_id', $cardId)
                ->where('render_id', $renderId)->firstOrFail();
            $render = DB::table('tenant_document_render_jobs')->where('tenant_id', $tenant)->where('id', $renderId)
                ->where('template_id', $card->template_id)->where('output_format', 'pdf')->firstOrFail();
            abort_unless($render->status === 'rendered' && now()->lessThan($render->expires_at), 409);
            $path = 'digital-id/'.$tenant.'/'.$renderId.'.pdf';
            $artifact = DB::table('tenant_document_artifacts')->where('tenant_id', $tenant)->where('render_job_id', $renderId)
                ->where('object_key_hash', hash('sha256', $path))->where('media_type', 'application/pdf')->lockForUpdate()->firstOrFail();
            abort_unless($artifact->status === 'released' && now()->lessThan($artifact->expires_at), 409);
            abort_unless(DB::table('tenant_document_release_approvals')->where('tenant_id', $tenant)
                ->where('artifact_id', $artifact->id)->where('artifact_checksum', $artifact->content_checksum)->exists(), 409);
            abort_unless(Storage::disk('local')->exists($path), 409);
            $pdf = Storage::disk('local')->get($path);
            abort_unless(is_string($pdf) && str_starts_with($pdf, '%PDF-') && strlen($pdf) === (int) $artifact->byte_size
                && hash_equals($artifact->content_checksum, hash('sha256', $pdf)), 409);

            return $pdf;
        });
    }
}
