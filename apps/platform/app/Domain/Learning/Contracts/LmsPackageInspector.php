<?php

namespace App\Domain\Learning\Contracts;

use App\Domain\Learning\Models\LearningArtifact;

interface LmsPackageInspector
{
    /**
     * Inspect a quarantined archive without executing package content.
     *
     * @return array{
     *   manifest_checksum:string,
     *   archive_entry_count:int,
     *   expanded_size_bytes:int,
     *   path_traversal_detected:bool,
     *   active_content_detected:bool,
     *   malware_scan_status:string
     * }
     */
    public function inspect(LearningArtifact $artifact): array;
}
