<?php

use App\Domain\Documents\DigitalIdPdfRenderer;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

function m4RenderedAcceptanceQrSvg(string $payload): string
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

function m4RenderedAcceptancePreviewSvg(string $qrSvg): string
{
    $qr = base64_encode($qrSvg);

    // Synthetic layout fixture; not an approved reference capture.
    return '<svg xmlns="http://www.w3.org/2000/svg" width="340" height="500" viewBox="0 0 340 500">
      <rect width="340" height="500" fill="#fff"/>
      <rect width="340" height="58" fill="#0d6efd"/>
      <text x="58" y="35" font-family="Arial" font-size="16" font-weight="600" fill="#fff">Test School</text>
      <circle cx="314" cy="29" r="11" fill="#fff" opacity=".95"/>
      <rect x="138" y="78" width="64" height="64" rx="9" fill="#e2e8f0"/>
      <circle cx="170" cy="99" r="13" fill="#94a3b8"/><path d="M145 137q25-34 50 0" fill="#94a3b8"/>
      <text x="170" y="171" text-anchor="middle" font-family="Arial" font-size="16" font-weight="600" fill="#212529">Test Student</text>
      <text x="170" y="191" text-anchor="middle" font-family="Arial" font-size="11" fill="#6c757d">Student · Test Class</text>
      <text x="24" y="230" font-family="Arial" font-size="11" fill="#6c757d">Adm No</text><text x="180" y="230" font-family="Arial" font-size="11" fill="#212529">TEST-STUDENT-001</text>
      <text x="24" y="255" font-family="Arial" font-size="11" fill="#6c757d">Class</text><text x="180" y="255" font-family="Arial" font-size="11" fill="#212529">Test Class</text>
      <text x="24" y="280" font-family="Arial" font-size="11" fill="#6c757d">Valid Till</text><text x="180" y="280" font-family="Arial" font-size="11" fill="#212529">Mar 2027</text>
      <path d="M16 304H324" stroke="#dee2e6"/>
      <text x="24" y="347" font-family="Arial" font-size="11" fill="#6c757d">Scan to verify</text>
      <rect x="264" y="321" width="52" height="52" fill="#fff"/>
      <image href="data:image/svg+xml;base64,'.$qr.'" x="268" y="325" width="44" height="44"/>
    </svg>';
}

it('renders the PDF to a 340x500 image and records its pixel comparison with a synthetic layout fixture', function (): void {
    $payload = 'rektrs-id:v1:'.str_repeat('a', 64);
    $renderer = new DigitalIdPdfRenderer;
    $pdf = $renderer->render('Test Student', 'TEST-STUDENT-001', 'student', 'Mar 2027', $payload, 'preskool-blue', 'Test School', 'Student · Test Class');
    $directory = storage_path('framework/testing/digital-id-visual-'.bin2hex(random_bytes(8)));
    if (! is_dir($directory)) {
        mkdir($directory, 0770, true);
    }
    $pdfPath = $directory.'/generated.pdf';
    $pngPrefix = $directory.'/generated';
    $referenceSvg = $directory.'/preskool-preview.svg';
    $referencePng = $directory.'/preskool-preview.png';
    file_put_contents($pdfPath, $pdf);
    file_put_contents($referenceSvg, m4RenderedAcceptancePreviewSvg(m4RenderedAcceptanceQrSvg($payload)));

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

    // The raster fixture is a synthetic reconstruction, not the original reference capture.
    $diff = new Process(['compare', '-metric', 'RMSE', $pngPrefix.'.png', $referencePng, $directory.'/pixel-diff.png']);
    $diff->run();
    expect($diff->getExitCode())->toBeIn([0, 1]);
    expect(preg_match('/\(([0-9.eE+-]+)\)/', trim($diff->getErrorOutput()), $metric))->toBe(1);
    $error = (float) $metric[1];
    $deltas = [
        'portrait' => 'Synthetic placeholder only; no source portrait is used.',
        'layout' => 'Both images are 340x500; pixel differences are recorded rather than claimed as a pixel-perfect match.',
    ];
    file_put_contents($directory.'/comparison.json', json_encode([
        'reference' => 'synthetic reconstruction; original reference capture not verified',
        'generated_image' => $pngPrefix.'.png',
        'reference_image' => $referencePng,
        'dimensions' => '340x500',
        'similarity_metric' => 'normalized RMSE',
        'normalized_error' => $error,
        'remaining_deltas' => $deltas,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    expect($error)->toBeGreaterThanOrEqual(0.0)
        ->and($error)->toBeLessThanOrEqual(0.35)
        ->and(file_exists($directory.'/pixel-diff.png'))->toBeTrue();
});

it('independently decodes the QR from the rasterized PDF to the exact card payload', function (): void {
    $payload = 'rektrs-id:v1:'.str_repeat('c', 64);
    $pdf = (new DigitalIdPdfRenderer)->render('Test Student', 'TEST-QR-001', 'student', '2027-12-08', $payload);
    $directory = storage_path('framework/testing/digital-id-qr-'.bin2hex(random_bytes(8)));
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
        ->and($view)->toContain('application/pdf');
    $manifestPath = public_path('build/manifest.json');
    expect(file_exists($manifestPath))->toBeTrue();
    $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    expect($manifest)->toHaveKey('resources/css/digital-id-print.css');
    expect(is_file(public_path('build/'.$manifest['resources/css/digital-id-print.css']['file'])))->toBeTrue();
    expect($view)->not->toContain('contentWindow.print()');
});
