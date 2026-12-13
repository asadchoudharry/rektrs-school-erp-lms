<?php

use App\\Domain\\Documents\\DigitalIdPdfRenderer;
use Symfony\\Component\\Process\\Process;
use Tests\\TestCase;

uses(TestCase::class);

it('rasterizes the synthetic card at the exact 340x500 canvas while owner artwork remains pending', function (): void {
    $payload = 'rektrs-id:v1:'.str_repeat('a', 64);
    $pdf = (new DigitalIdPdfRenderer)->render(
        'Test Student',
        'TEST-STUDENT-001',
        'student',
        '2027-03-31',
        $payload,
        'preskool-blue',
        'Test School',
        'Student · Test Class',
    );

    $directory = storage_path('framework/testing/digital-id-visual-'.bin2hex(random_bytes(8)));
    if (! is_dir($directory)) {
        mkdir($directory, 0770, true);
    }

    $pdfPath = $directory.'/generated.pdf';
    $pngPrefix = $directory.'/generated';
    file_put_contents($pdfPath, $pdf);

    $raster = new Process(['pdftoppm', '-f', '1', '-singlefile', '-r', '72', '-png', $pdfPath, $pngPrefix]);
    $raster->mustRun();

    $dimensions = new Process(['identify', '-format', '%wx%h', $pngPrefix.'.png']);
    $dimensions->mustRun();

    expect(trim($dimensions->getOutput()))->toBe('340x500')
        ->and($pdf)->toContain('/MediaBox [0 0 340 500]')
        ->and($pdf)->toContain('Test School')
        ->and($pdf)->toContain('TEST-STUDENT-001');

    // The approved final PNG/logo and owner sign-off are intentionally external inputs.
    // Do not compare against a fabricated reference or claim visual approval here.
});

it('independently decodes the QR from the rasterized PDF to the exact synthetic card payload', function (): void {
    $payload = 'rektrs-id:v1:'.str_repeat('c', 64);
    $pdf = (new DigitalIdPdfRenderer)->render(
        'Test Student',
        'TEST-QR-001',
        'student',
        '2027-12-08',
        $payload,
    );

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

it('ships the print stylesheet in the production Vite manifest and omits a nonfunctional print button', function (): void {
    $css = file_get_contents(resource_path('css/digital-id-print.css'));
    $view = file_get_contents(resource_path('views/digital-id/print.blade.php'));

    expect($css)->toContain('@page')
        ->and($css)->toContain('size: 340px 500px')
        ->and($css)->toContain('margin: 0')
        ->and($css)->toContain('width: 340px !important')
        ->and($css)->toContain('height: 500px !important')
        ->and($css)->toContain('display: none !important')
        ->and($view)->toContain('digital-id-pdf')
        ->and($view)->toContain('application/pdf')
        ->and($view)->toContain('Download PDF')
        ->and($view)->not->toContain('contentWindow.print()');

    $manifestPath = public_path('build/manifest.json');
    expect(file_exists($manifestPath))->toBeTrue();

    $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    expect($manifest)->toHaveKey('resources/css/digital-id-print.css')
        ->and(is_file(public_path('build/'.$manifest['resources/css/digital-id-print.css']['file'])))->toBeTrue();
});
