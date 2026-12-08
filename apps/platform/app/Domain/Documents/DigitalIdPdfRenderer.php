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

    public function render(string $name, string $number, string $kind, string $validUntil, string $qr, string $artwork = 'preskool-blue', string $institutionName = 'School', string $subtitle = ''): string
    {
        if (! in_array($kind, ['student', 'staff'], true) || preg_match('/^rektrs-id:v1:[a-f0-9]{64}$/D', $qr) !== 1) {
            throw new InvalidArgumentException('Invalid digital ID render input.');
        }

        $matrix = Encoder::encode($qr, ErrorCorrectionLevel::M())->getMatrix();
        $size = $matrix->getWidth();
        $unit = 76 / ($size + 8);
        $stream = "0.96 0.97 0.99 rg 0 0 340 500 re f\n";
        $stream .= self::artworkColor($artwork)." rg 0 412 340 88 re f\n";
        $stream .= '1 1 1 rg '.$this->text($institutionName, 22, 466, 16);
        $stream .= $this->text('DIGITAL ID CARD', 22, 441, 9);
        $stream .= "0.13 0.23 0.40 rg\n";
        $stream .= "170 365 35 35 re f\n";
        $initials = strtoupper(substr($name, 0, 1));
        $stream .= '1 1 1 rg '.$this->text($initials, 183, 377, 16);
        $stream .= "0.12 0.16 0.23 rg\n";
        $stream .= $this->text($name, 22, 335, 16);
        $stream .= $this->text($subtitle !== '' ? $subtitle : strtoupper($kind), 22, 314, 10);
        $stream .= "0.80 0.83 0.87 RG 22 292 m 318 292 l S\n";
        $labelX = 22;
        $valueX = 142;
        $stream .= "0.42 0.46 0.52 rg\n";
        $stream .= $this->text($kind === 'student' ? 'Adm No' : 'Employee ID', $labelX, 265, 9);
        $stream .= "0.12 0.16 0.23 rg\n";
        $stream .= $this->text($number, $valueX, 265, 10);
        $stream .= "0.42 0.46 0.52 rg\n";
        $stream .= $this->text($kind === 'student' ? 'Class' : 'Department', $labelX, 239, 9);
        $stream .= "0.12 0.16 0.23 rg\n";
        $stream .= $this->text($subtitle !== '' ? $subtitle : '-', $valueX, 239, 10);
        $stream .= "0.42 0.46 0.52 rg\n";
        $stream .= $this->text('Valid Till', $labelX, 213, 9);
        $stream .= "0.12 0.16 0.23 rg\n";
        $stream .= $this->text($validUntil, $valueX, 213, 10);
        $stream .= "0.80 0.83 0.87 RG 22 186 m 318 186 l S\n";
        $stream .= "0.42 0.46 0.52 rg\n";
        $stream .= $this->text('Scan to verify', 22, 128, 11);
        $stream .= "1 1 1 rg 222 42 88 88 re f\n0 0 0 rg\n";
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $stream .= sprintf("%.4F %.4F %.4F %.4F re f\n", 228 + ($x + 4) * $unit, 48 + ($size - $y + 3) * $unit, $unit, $unit);
                }
            }
        }

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 340 500] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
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
