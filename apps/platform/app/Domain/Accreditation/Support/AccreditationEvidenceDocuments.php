<?php

namespace App\Domain\Accreditation\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AccreditationEvidenceDocuments
{
    /** @return Collection<int, \stdClass> */
    public function available(string $tenantId, string $institutionId): Collection
    {
        return $this->query($tenantId, $institutionId)
            ->orderByDesc('artifact.rendered_at')
            ->limit(100)
            ->get();
    }

    public function findAvailable(
        string $artifactId,
        string $tenantId,
        string $institutionId,
        bool $lockForUpdate = false,
    ): \stdClass {
        $query = $this->query($tenantId, $institutionId)
            ->where('artifact.id', $artifactId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $artifact = $query->first();

        if ($artifact === null) {
            throw ValidationException::withMessages([
                'document_artifact_id' => 'Select a released accreditation evidence document for the active institution.',
            ]);
        }

        return $artifact;
    }

    private function query(string $tenantId, string $institutionId): Builder
    {
        return DB::table('tenant_document_artifacts as artifact')
            ->join('tenant_document_render_jobs as render', function (JoinClause $join): void {
                $join->on('render.id', '=', 'artifact.render_job_id')
                    ->on('render.tenant_id', '=', 'artifact.tenant_id');
            })
            ->join('tenant_document_snapshots as snapshot', function (JoinClause $join): void {
                $join->on('snapshot.id', '=', 'render.snapshot_id')
                    ->on('snapshot.tenant_id', '=', 'render.tenant_id');
            })
            ->join('tenant_document_release_approvals as release', function (JoinClause $join): void {
                $join->on('release.artifact_id', '=', 'artifact.id')
                    ->on('release.tenant_id', '=', 'artifact.tenant_id')
                    ->on('release.artifact_checksum', '=', 'artifact.content_checksum');
            })
            ->where('artifact.tenant_id', $tenantId)
            ->where('snapshot.tenant_id', $tenantId)
            ->where('snapshot.domain', 'accreditation')
            ->where('snapshot.purpose', 'accreditation_evidence')
            ->where('snapshot.subject_scope_hash', hash('sha256', 'institution:'.$institutionId))
            ->where('snapshot.expires_at', '>', now())
            ->where('artifact.status', 'released')
            ->where('artifact.expires_at', '>', now())
            ->where('release.approved_at', '<=', now())
            ->select([
                'artifact.id',
                'artifact.media_type',
                'artifact.rendered_at',
                'artifact.expires_at',
                'artifact.content_checksum',
            ]);
    }
}
