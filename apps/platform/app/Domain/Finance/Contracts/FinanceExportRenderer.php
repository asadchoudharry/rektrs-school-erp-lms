<?php

namespace App\Domain\Finance\Contracts;

use App\Domain\Finance\Models\FinanceExportJob;

interface FinanceExportRenderer
{
    /**
     * @return array{disk:string,path:string,checksum:string,mime:string,size_bytes:int}
     */
    public function render(FinanceExportJob $job): array;
}
