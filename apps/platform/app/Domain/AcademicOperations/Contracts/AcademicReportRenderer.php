<?php

namespace App\Domain\AcademicOperations\Contracts;

use App\Domain\AcademicOperations\Models\AcademicReportJob;

interface AcademicReportRenderer
{
    /**
     * @return array{disk:string,path:string,checksum:string,mime:string,size_bytes:int}
     */
    public function render(AcademicReportJob $report): array;
}
