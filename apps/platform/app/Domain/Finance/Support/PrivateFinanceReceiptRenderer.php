<?php

namespace App\Domain\Finance\Support;

use App\Domain\Finance\Contracts\FinanceReceiptRenderer;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Finance\Models\FinanceReceiptJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PrivateFinanceReceiptRenderer implements FinanceReceiptRenderer
{
    /** @return array{disk:string,path:string,checksum:string,mime:string,size_bytes:int} */
    public function render(FinanceReceiptJob $job): array
    {
        $payment = FinancePayment::query()
            ->where('institution_id', $job->institution_id)
            ->whereKey($job->finance_payment_id)
            ->where('status', 'posted')
            ->firstOrFail();
        $account = FamilyAccount::query()
            ->where('institution_id', $job->institution_id)
            ->whereKey($payment->family_account_id)
            ->firstOrFail();
        $school = (string) (DB::table('institutions')
            ->where('tenant_id', $job->tenant_id)
            ->where('id', $job->institution_id)
            ->value('name') ?? 'School');
        $allocations = DB::table('finance_payment_allocations as allocations')
            ->join('finance_documents as documents', function ($join): void {
                $join->on('documents.id', '=', 'allocations.finance_document_id')
                    ->on('documents.tenant_id', '=', 'allocations.tenant_id');
            })
            ->where('allocations.tenant_id', $job->tenant_id)
            ->where('allocations.finance_payment_id', $payment->getKey())
            ->orderBy('documents.document_number')
            ->get(['documents.document_number', 'allocations.amount_minor', 'documents.currency']);

        $lines = [
            [$school, 15],
            ['PAYMENT RECEIPT', 12],
            ['Receipt: '.$payment->receipt_number, 10],
            ['Date: '.CarbonImmutable::parse($payment->received_at)->format('Y-m-d H:i'), 9],
            ['Family account: '.$account->account_number, 9],
            ['Payment channel: '.strtoupper(str_replace('_', ' ', $payment->channel)), 9],
            ['Provider: '.$payment->provider, 9],
        ];
        if (is_string($payment->provider_reference) && $payment->provider_reference !== '') {
            $lines[] = ['Reference: '.$payment->provider_reference, 9];
        }
        $lines[] = ['Amount: '.$payment->currency.' '.number_format(((int) $payment->amount_minor) / 100, 2), 12];
        $lines[] = ['Allocated invoices', 10];
        if ($allocations->isEmpty()) {
            $lines[] = ['Unallocated payment', 9];
        } else {
            foreach ($allocations as $allocation) {
                $lines[] = [
                    $allocation->document_number.': '.$allocation->currency.' '.number_format(((int) $allocation->amount_minor) / 100, 2),
                    9,
                ];
            }
        }
        $lines[] = ['Status: POSTED', 10];
        $lines[] = ['This receipt confirms a posted ledger payment.', 8];

        $pdf = $this->pdf($lines, $job->format);
        $path = 'finance-receipts/'.$job->tenant_id.'/'.$job->getKey().'.pdf';
        if (! Storage::disk('local')->put($path, $pdf)) {
            throw new RuntimeException('Unable to store the private finance receipt artifact.');
        }

        return [
            'disk' => 'local',
            'path' => $path,
            'checksum' => hash('sha256', $pdf),
            'mime' => 'application/pdf',
            'size_bytes' => strlen($pdf),
        ];
    }

    /** @param list<array{0:string,1:int}> $lines */
    private function pdf(array $lines, string $format): string
    {
        $thermal = $format === 'thermal';
        $width = $thermal ? 226.77 : 595.28;
        $margin = $thermal ? 16 : 48;
        $lineHeight = $thermal ? 17 : 25;
        $height = $thermal
            ? max(360, count($lines) * $lineHeight + 80)
            : max(842, count($lines) * $lineHeight + 100);
        $stream = '';
        $y = $height - 48;

        foreach ($lines as [$value, $size]) {
            $ascii = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
            $text = substr((string) ($ascii === false ? '' : $ascii), 0, 110);
            $text = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $text);
            $stream .= sprintf(
                "BT /F1 %d Tf %d %d Td (%s) Tj ET\n",
                max(8, min(15, $size)),
                $margin,
                $y,
                $text,
            );
            $y -= $lineHeight;
        }

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
                $width,
                $height,
            ),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($stream).">>\nstream\n".$stream.'endstream',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
