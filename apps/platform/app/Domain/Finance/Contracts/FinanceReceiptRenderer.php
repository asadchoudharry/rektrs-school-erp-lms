<?php

namespace App\Domain\Finance\Contracts;

use App\Domain\Finance\Models\FinanceReceiptJob;

interface FinanceReceiptRenderer
{
    /**
     * @return array{disk:string,path:string,checksum:string,mime:string,size_bytes:int}
     */
    public function render(FinanceReceiptJob $job): array;
}
