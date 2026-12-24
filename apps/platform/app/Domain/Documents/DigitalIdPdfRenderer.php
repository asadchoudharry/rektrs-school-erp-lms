<?php

namespace App\Domain\Documents;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use InvalidArgumentException;

final class DigitalIdPdfRenderer
{
    public const LAYOUT = 'preskool-card-v1';

    public const ARTWORK = ['preskool-blue', 'preskool-green', 'preskool-navy'];

    public static function artworkColor(string $artwork): string
    {
        return match ($artwork) {
            'preskool-blue' => '0.24 0.48 0.85',
            'preskool-green' => '0.10 0.45 0.30',
            'preskool-navy' => '0.13 0.23 0.40',
            default => throw new InvalidArgumentException('Unknown digital ID artwork.'),
        };
    }

    public function render(string $name, string $number, string $kind, string $validUntil, string $qr, string $artwork = 'preskool-blue'): string
    {
        if (! in_array($kind, ['student', 'staff'], true) || preg_match('/^rektrs-id:v1:[a-f0-9]{64}$/D', $qr) !== 1) {
            throw new InvalidArgumentException('Invalid digital ID render input.');
        }

        $matrix = Encoder::encode($qr, ErrorCorrectionLevel::M())->getMatrix();
        $size = $matrix->getWidth();
        $unit = 76 / ($size + 8);
        $stream = "0.96 0.97 0.99 rg 0 0 240 330 re f\n";
        $stream .= self::artworkColor($artwork)." rg 0 272 240 58 re f\n";
        $stream .= '1 1 1 rg '.$this->text('REKTRS', 18, 306, 18);
        $stream .= $this->text(strtoupper($kind).' ID CARD', 18, 286, 10);
        $stream .= '0.12 0.16 0.23 rg '.$this->text($name, 18, 242, 14);
        $stream .= $this->text('ID: '.$number, 18, 213, 12);
        $stream .= $this->text('Valid Till: '.$validUntil, 18, 190, 11);
        $stream .= "0.8 0.83 0.87 RG 18 150 m 222 150 l S\n";
        $stream .= $this->text('Scan to verify', 18, 126, 10);
        $stream .= "1 1 1 rg 82 25 76 76 re f\n0 0 0 rg\n";
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $stream .= sprintf("%.4F %.4F %.4F %.4F re f\n", 82 + ($x + 4) * $unit, 25 + ($size - $y + 3) * $unit, $unit, $unit);
                }
            }
        }

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 240 330] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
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

    private function text(string $value, int $x, int $y, int $size): string
    {
        $ascii = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
        $safe = substr($ascii === false ? '' : $ascii, 0, 32);
        $safe = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $safe);

        return "BT /F1 {$size} Tf {$x} {$y} Td ({$safe}) Tj ET\n";
    }
}
