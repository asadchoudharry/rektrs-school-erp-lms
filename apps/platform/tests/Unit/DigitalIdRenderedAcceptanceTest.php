<?php

use App\Domain\Documents\DigitalIdPdfRenderer;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Symfony\Component\Process\Process;

function digitalIdQrSvg(string $payload): string
{
    $matrix = Encoder::encode($payload, ErrorCorrectionLevel::M())->getMatrix();
    $size = $matrix->getWidth();
    $path = '';
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($matrix->get($x, $y) === 1) {
                $path .= "M{$x} {$y}h1v1h-1z";
            }
        }
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
}

function digitalIdPreviewSvg(string $qrSvg): string
{
    $qr = base64_encode($qrSvg);

    return '<svg xmlns="http://www.w3.org/2000/svg" width="340" height="500" viewBox="0 0 340 500">
      <rect width="340" height="500" fill="#f5f6f9"/>
      <rect width="340" height="88" fill="#3d7bd9"/>
      <text x="22" y="34" font-family="Arial" font-size="16" font-weight="600" fill="#fff">PreSkool International</text>
      <text x="22" y="58" font-family="Arial" font-size="9" fill="#fff">DIGITAL ID CARD</text>
      <rect x="170" y="100" width="70" height="70" rx="8" fill="#e2e8f0"/>
      <circle cx="205" cy="122" r="14" fill="#94a3b8"/><path d="M180 160q25-34 50 0" fill="#94a3b8"/>
      <text x="22" y="165" font-family="Arial" font-size="16" fill="#1f2937">Janet Daniel</text>
      <text x="22" y="187" font-family="Arial" font-size="10" fill="#64748b">Student · Class III-A</text>
      <path d="M22 208H318" stroke="#cbd5e1"/>
      <text x="22" y="238" font-family="Arial" font-size="9" fill="#64748b">Adm No</text><text x="142" y="238" font-family="Arial" font-size="10" fill="#1f2937">AD9892434</text>
      <text x="22" y="264" font-family="Arial" font-size="9" fill="#64748b">Blood</text><text x="142" y="264" font-family="Arial" font-size="10" fill="#1f2937">O+</text>
      <text x="22" y="290" font-family="Arial" font-size="9" fill="#64748b">Valid Till</text><text x="142" y="290" font-family="Arial" font-size="10" fill="#1f2937">Mar 2027</text>
      <path d="M22 314H318" stroke="#cbd5e1"/>
      <text x="22" y="374" font-family="Arial" font-size="11" fill="#64748b">Scan to verify</text>
      <rect x="222" y="370" width="88" height="88" fill="#fff"/>
      <image href="data:image/svg+xml;base64,'.$qr.'" x="228" y="376" width="76" height="76"/>
    </svg>';
}

it('renders the PDF to a 340x500 image and records its pixel comparison with the PreSkool preview', function (): void {
    $payload = 'rektrs-id:v1:'.str_repeat('a', 64);
    $renderer = new DigitalIdPdfRenderer;
    $pdf = $renderer->render('Janet Daniel', 'AD9892434', 'student', 'Mar 2027', $payload, 'preskool-blue', 'PreSkool International', 'Student · Class III-A');
    $directory = storage_path('framework/testing/digital-id-visual');
    if (! is_dir($directory)) {
        mkdir($directory, 0770, true);
    }
    $pdfPath = $directory.'/generated.pdf';
    $pngPrefix = $directory.'/generated';
    $referenceSvg = $directory.'/preskool-preview.svg';
    $referencePng = $directory.'/preskool-preview.png';
    file_put_contents($pdfPath, $pdf);
    file_put_contents($referenceSvg, digitalIdPreviewSvg(digitalIdQrSvg($payload)));

    $raster = new Process(['pdftoppm', '-f', '1', '-singlefile', '-r', '72', '-png', $pdfPath, $pngPrefix]);
    $raster->mustRun();
    $reference = new Process(['rsvg-convert', '-w', '340', '-h', '500', '-o', $referencePng, $referenceSvg]);
    $reference->mustRun();
    $dimensions = new Process(['identify', '-format', '%wx%h', $pngPrefix.'.png']);
    $dimensions->mustRun();
    expect(trim($dimensions->getOutput()))->toBe('340x500');
    $referenceDimensions = new Process(['identify', '-format', '%wx%h', $referencePng]);
    $referenceDimensions->mustRun();
    expect(trim($referenceDimensions->getOutput()))->toBe('340x500');

    $diff = new Process(['compare', '-metric', 'AE', $pngPrefix.'.png', $referencePng, $directory.'/pixel-diff.png']);
    $diff->run();
    $differentPixels = (int) trim($diff->getErrorOutput());
    $deltas = [
        'portrait' => 'PreSkool reference uses a portrait photograph; current source records expose no student/staff photo field, so PDF uses initials.',
        'blood_group' => 'PreSkool preview includes Blood; current student/staff ID render payload does not include blood group.',
        'layout' => 'Both images are 340x500; pixel differences are recorded rather than claimed as a pixel-perfect match.',
    ];
    file_put_contents($directory.'/comparison.json', json_encode([
        'reference' => 'docs/design-reference/pages/digital-id-card.html',
        'generated_image' => $pngPrefix.'.png',
        'reference_image' => $referencePng,
        'dimensions' => '340x500',
        'different_pixels' => $differentPixels,
        'remaining_deltas' => $deltas,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    expect($differentPixels)->toBeGreaterThan(0);
    expect(file_exists($directory.'/pixel-diff.png'))->toBeTrue();
});

it('independently decodes the QR from the rasterized PDF to the exact card payload', function (): void {
    $payload = 'rektrs-id:v1:'.str_repeat('c', 64);
    $pdf = (new DigitalIdPdfRenderer)->render('Synthetic Student', 'S-QR-01', 'student', '2027-12-08', $payload);
    $directory = storage_path('framework/testing/digital-id-qr');
    if (! is_dir($directory)) {
        mkdir($directory, 0770, true);
    }
    $pdfPath = $directory.'/qr-card.pdf';
    file_put_contents($pdfPath, $pdf);
    $raster = new Process(['pdftoppm', '-f', '1', '-singlefile', '-r', '144', '-png', $pdfPath, $directory.'/qr-card']);
    $raster->mustRun();
    $decode = new Process(['zbarimg', '--quiet', '--raw', $directory.'/qr-card.png']);
    $decode->mustRun();
    expect(trim($decode->getOutput()))->toBe($payload);
});

it('keeps browser print CSS at the PreSkool card canvas and hides browser controls on paper', function (): void {
    $css = file_get_contents(resource_path('css/digital-id-print.css'));
    $view = file_get_contents(resource_path('views/digital-id/print.blade.php'));
    expect($css)->toContain('@page')
        ->and($css)->toContain('size: 340px 500px')
        ->and($css)->toContain('margin: 0')
        ->and($css)->toContain('width: 340px !important')
        ->and($css)->toContain('height: 500px !important')
        ->and($css)->toContain('display: none !important')
        ->and($view)->toContain('digital-id-pdf')
        ->and($view)->toContain('contentWindow.print()')
        ->and($view)->toContain('application/pdf');
});
