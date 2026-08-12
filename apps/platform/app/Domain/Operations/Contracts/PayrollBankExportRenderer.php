<?php

namespace App\Domain\Operations\Contracts;

use App\Domain\Operations\Models\PayrollBankExportJob;

interface PayrollBankExportRenderer
{
    /** @return array{disk:string,path:string,checksum:string,size_bytes:int} */
    public function render(PayrollBankExportJob $job): array;
}
